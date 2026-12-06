<?php
/**
 * api/vistorias.php
 * CRUD de Vistorias.
 *
 * GET    ?id=X -> retorna 1 vistoria (com sinais)
 * GET          -> lista vistorias
 * POST         -> cria vistoria (transação: vistoria + sinalInstabilidade)
 * PUT    ?id=X -> edita vistoria (só o técnico responsável; não há inativação)
 */

require_once __DIR__ . '/../config/database.php';

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id     = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $pdo = getPDO();
} catch (PDOException $e) {
    jsonErr('Conexao', 'Falha ao conectar.', 500);
}

// ============================================================
// GET — listar ou buscar 1 vistoria
// ============================================================
if ($metodo === 'GET') {
    requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT v.*, i.idimovel, e.logradouro, e.numero,
                    b.nome AS bairro_nome,
                    u.nome AS tecnico_nome
             FROM vistoria v
             JOIN imovel i   ON v.imovel_idimovel = i.idimovel
             JOIN endereco e ON i.endereco_idendereco = e.idendereco
             JOIN bairro b   ON e.bairro_idbairro = b.idbairro
             JOIN usuario u  ON v.tecnico_idtecnico = u.idusuario
             WHERE v.idvistoria = ?"
        );
        $stmt->execute([$id]);
        $vistoria = $stmt->fetch();
        if (!$vistoria) jsonErr('Nao encontrado', 'Vistoria nao existe.', 404);

        $stmt2 = $pdo->prepare("SELECT sinal FROM sinalInstabilidade WHERE vistoria_idvistoria = ?");
        $stmt2->execute([$id]);
        $vistoria['sinais'] = $stmt2->fetchAll(PDO::FETCH_COLUMN);

        jsonOk($vistoria, 'Vistoria encontrada.');
    }

    $stmt = $pdo->query(
        "SELECT v.idvistoria, v.data, v.motivo, v.nivelRisco,
                v.observacoes, v.ativo, v.ocorrencia_idocorrencia,
                i.idimovel, e.logradouro, e.numero,
                b.idbairro, b.nome AS bairro_nome,
                i.areaRisco_idareaRisco, ar.codigo AS area_codigo,
                v.tecnico_idtecnico,
                u.nome AS tecnico_nome
         FROM vistoria v
         JOIN imovel i   ON v.imovel_idimovel = i.idimovel
         JOIN endereco e ON i.endereco_idendereco = e.idendereco
         JOIN bairro b   ON e.bairro_idbairro = b.idbairro
         JOIN usuario u  ON v.tecnico_idtecnico = u.idusuario
         LEFT JOIN areaRisco ar ON i.areaRisco_idareaRisco = ar.idareaRisco
         ORDER BY v.data DESC, v.idvistoria DESC"
    );
    $vistorias = $stmt->fetchAll();

    // Buscar sinais de todas as vistorias
    $stmtS = $pdo->query("SELECT vistoria_idvistoria, sinal FROM sinalInstabilidade");
    $mapaSinais = [];
    foreach ($stmtS->fetchAll() as $row) {
        $mapaSinais[$row['vistoria_idvistoria']][] = $row['sinal'];
    }
    foreach ($vistorias as &$v) {
        $v['sinais'] = $mapaSinais[$v['idvistoria']] ?? [];
    }
    unset($v);

    jsonOk($vistorias, 'Lista de vistorias.');
}

// ============================================================
// POST — criar vistoria
// ============================================================
if ($metodo === 'POST') {
    // F6: somente o tecnico vistoriador cadastra vistorias
    $usuario = requirePerfil(['tecnico']);

    $body = readJsonBody();

    exigirCampo($body, 'imovel', 'Imovel');
    exigirCampo($body, 'data', 'Data da vistoria');
    exigirCampo($body, 'motivo', 'Motivo');
    exigirCampo($body, 'nivelRisco', 'Parecer tecnico');

    $motivoBD = mapUI2BD('motivo', $body['motivo']);
    $nivelBD  = mapUI2BD('nivelRisco', $body['nivelRisco']);
    $sinais   = $body['sinais'] ?? [];
    $ocorrenciaId = !empty($body['ocorrencia']) ? (int) $body['ocorrencia'] : null;

    // Se motivo = ocorrência, exige ocorrência vinculada
    if ($motivoBD === 'ocorrencia' && !$ocorrenciaId) {
        jsonErr('Campo obrigatorio', 'Informe a ocorrencia vinculada.', 422);
    }
    if ($motivoBD !== 'ocorrencia') $ocorrenciaId = null;
    // F6: data não futura, imóvel cadastrado e ativo, enums válidos, iminente exige observações
    $dataVistoria = validarDataNaoFutura((string) $body['data'], 'Data da vistoria');
    if (!in_array($motivoBD, ['rotina', 'solicitacao', 'ocorrencia'], true)) jsonErr('Motivo invalido', 'Use rotina, solicitacao ou ocorrencia.', 422);
    if (!in_array($nivelBD, ['sem_risco', 'risco_moderado', 'risco_iminente'], true)) jsonErr('Parecer invalido', 'Use sem risco, risco moderado ou risco iminente.', 422);
    $stA = $pdo->prepare("SELECT ativo FROM imovel WHERE idimovel = ?");
    $stA->execute([(int) $body['imovel']]);
    $imAtivo = $stA->fetchColumn();
    if ($imAtivo === false) jsonErr('Imovel invalido', 'O imovel informado nao existe.', 422);
    if ((int) $imAtivo !== 1) jsonErr('Imovel invalido', 'O imovel informado esta inativo.', 422);
    if ($nivelBD === 'risco_iminente' && trim((string) ($body['observacoes'] ?? '')) === '') {
        jsonErr('Campo obrigatorio', 'Descricao obrigatoria para parecer de risco iminente.', 422);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO vistoria
                (data, motivo, nivelRisco, observacoes, ativo,
                 imovel_idimovel, tecnico_idtecnico, ocorrencia_idocorrencia)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?)"
        );
        $stmt->execute([
            $dataVistoria,
            $motivoBD,
            $nivelBD,
            $body['observacoes'] ?? null,
            (int) $body['imovel'],
            $usuario['idusuario'],
            $ocorrenciaId,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        if (is_array($sinais) && count($sinais) > 0) {
            $stmtS = $pdo->prepare(
                "INSERT INTO sinalInstabilidade (sinal, vistoria_idvistoria) VALUES (?, ?)"
            );
            foreach ($sinais as $s) {
                $stmtS->execute([mapUI2BD('sinal', $s), $novoId]);
            }
        }

        atualizarSituacaoImovel($pdo, (int) $body['imovel']); // F8, mesma transação (NF 08.1)
        $pdo->commit();
        jsonOk(['idvistoria' => $novoId], 'Vistoria cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar vistoria');
    }
}

// ============================================================
// PUT — editar vistoria (F6: só o técnico responsável)
// Vistorias não são inativadas: o histórico é corrigido por edição.
// ============================================================
if ($metodo === 'PUT') {
    $usuario = requirePerfil(['tecnico']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    $stmt = $pdo->prepare("SELECT tecnico_idtecnico FROM vistoria WHERE idvistoria = ?");
    $stmt->execute([$id]);
    $dono = $stmt->fetchColumn();
    if ($dono === false) jsonErr('Nao encontrado', 'Vistoria nao existe.', 404);
    if ((int) $dono !== (int) $usuario['idusuario']) {
        jsonErr('Acesso negado', 'Somente o tecnico responsavel pode editar esta vistoria.', 403);
    }

    $body = readJsonBody();
    exigirCampo($body, 'imovel', 'Imovel');
    exigirCampo($body, 'data', 'Data da vistoria');
    exigirCampo($body, 'motivo', 'Motivo');
    exigirCampo($body, 'nivelRisco', 'Parecer tecnico');

    $motivoBD = mapUI2BD('motivo', $body['motivo']);
    $nivelBD  = mapUI2BD('nivelRisco', $body['nivelRisco']);
    if (!in_array($motivoBD, ['rotina', 'solicitacao', 'ocorrencia'], true)) {
        jsonErr('Motivo invalido', 'Use rotina, solicitacao ou ocorrencia.', 422);
    }
    if (!in_array($nivelBD, ['sem_risco', 'risco_moderado', 'risco_iminente'], true)) {
        jsonErr('Parecer invalido', 'Use sem_risco, risco_moderado ou risco_iminente.', 422);
    }
    $ocorrenciaId = !empty($body['ocorrencia']) ? (int) $body['ocorrencia'] : null;
    if ($motivoBD === 'ocorrencia' && !$ocorrenciaId) {
        jsonErr('Campo obrigatorio', 'Informe a ocorrencia vinculada.', 422);
    }
    if ($motivoBD !== 'ocorrencia') $ocorrenciaId = null;
    $observacoes = trim((string) ($body['observacoes'] ?? ''));
    if ($nivelBD === 'risco_iminente' && $observacoes === '') {
        jsonErr('Campo obrigatorio', 'Descricao obrigatoria para risco iminente.', 422);
    }
    // F6: data não futura, imóvel cadastrado e ativo, enums válidos, iminente exige observações
    $dataVistoria = validarDataNaoFutura((string) $body['data'], 'Data da vistoria');
    if (!in_array($motivoBD, ['rotina', 'solicitacao', 'ocorrencia'], true)) jsonErr('Motivo invalido', 'Use rotina, solicitacao ou ocorrencia.', 422);
    if (!in_array($nivelBD, ['sem_risco', 'risco_moderado', 'risco_iminente'], true)) jsonErr('Parecer invalido', 'Use sem risco, risco moderado ou risco iminente.', 422);
    $stA = $pdo->prepare("SELECT ativo FROM imovel WHERE idimovel = ?");
    $stA->execute([(int) $body['imovel']]);
    $imAtivo = $stA->fetchColumn();
    if ($imAtivo === false) jsonErr('Imovel invalido', 'O imovel informado nao existe.', 422);
    if ((int) $imAtivo !== 1) jsonErr('Imovel invalido', 'O imovel informado esta inativo.', 422);
    if ($nivelBD === 'risco_iminente' && trim((string) ($body['observacoes'] ?? '')) === '') {
        jsonErr('Campo obrigatorio', 'Descricao obrigatoria para parecer de risco iminente.', 422);
    }    $sinais = $body['sinais'] ?? [];
    $stOld = $pdo->prepare("SELECT imovel_idimovel FROM vistoria WHERE idvistoria = ?");
    $stOld->execute([$id]);
    $imovelAntigo = (int) $stOld->fetchColumn();

    try {
        $pdo->beginTransaction();

        $pdo->prepare(
            "UPDATE vistoria SET
                data = ?, motivo = ?, nivelRisco = ?, observacoes = ?,
                imovel_idimovel = ?, ocorrencia_idocorrencia = ?
             WHERE idvistoria = ?"
        )->execute([
            $dataVistoria, $motivoBD, $nivelBD, $observacoes !== '' ? $observacoes : null,
            (int) $body['imovel'], $ocorrenciaId, $id,
        ]);

        // Sinais de instabilidade: substitui a lista inteira
        $pdo->prepare("DELETE FROM sinalInstabilidade WHERE vistoria_idvistoria = ?")->execute([$id]);
        if (is_array($sinais) && count($sinais) > 0) {
            $stmtS = $pdo->prepare("INSERT INTO sinalInstabilidade (sinal, vistoria_idvistoria) VALUES (?, ?)");
            foreach (array_unique($sinais) as $s) {
                $stmtS->execute([mapUI2BD('sinal', $s), $id]);
            }
        }

        // F8: recalcula a situação do imóvel (e do anterior, se a vistoria mudou de imóvel)
        atualizarSituacaoImovel($pdo, (int) $body['imovel']);
        if ($imovelAntigo && $imovelAntigo !== (int) $body['imovel']) atualizarSituacaoImovel($pdo, $imovelAntigo);
        $pdo->commit();
        jsonOk(null, 'Vistoria atualizada com sucesso.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Editar vistoria');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);