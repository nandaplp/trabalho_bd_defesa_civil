<?php
/**
 * api/vistorias.php
 * CRUD de Vistorias.
 *
 * GET    ?id=X -> retorna 1 vistoria (com sinais)
 * GET          -> lista vistorias
 * POST         -> cria vistoria (transação: vistoria + sinalInstabilidade)
 * DELETE ?id=X -> inativa vistoria (soft delete)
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
                b.nome AS bairro_nome,
                u.nome AS tecnico_nome
         FROM vistoria v
         JOIN imovel i   ON v.imovel_idimovel = i.idimovel
         JOIN endereco e ON i.endereco_idendereco = e.idendereco
         JOIN bairro b   ON e.bairro_idbairro = b.idbairro
         JOIN usuario u  ON v.tecnico_idtecnico = u.idusuario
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
    $usuario = requireAuth();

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

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO vistoria
                (data, motivo, nivelRisco, observacoes, ativo,
                 imovel_idimovel, tecnico_idtecnico, ocorrencia_idocorrencia)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?)"
        );
        $stmt->execute([
            $body['data'],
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

        $pdo->commit();
        jsonOk(['idvistoria' => $novoId], 'Vistoria cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar vistoria');
    }
}

// ============================================================
// DELETE — inativar vistoria
// ============================================================
if ($metodo === 'DELETE') {
    requireAuth();
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("UPDATE vistoria SET ativo = 0 WHERE idvistoria = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Vistoria nao existe.', 404);
        }
        jsonOk(null, 'Vistoria inativada com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar vistoria');
    }
}

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);