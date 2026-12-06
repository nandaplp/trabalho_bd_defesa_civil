<?php
/**
 * api/imoveis.php
 * CRUD de Imóveis.
 *
 * GET    ?id=X -> retorna 1 imóvel (com endereço)
 * GET          -> lista imóveis
 * POST         -> cria imóvel (transação: endereco + imovel)
 * DELETE ?id=X -> inativa imóvel (soft delete)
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
// GET — listar ou buscar 1 imóvel
// ============================================================
if ($metodo === 'GET') {
    requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT i.*, e.logradouro, e.numero, e.complemento, e.CEP,
                    b.idbairro, b.nome AS bairro_nome,
                    a.codigo AS area_codigo
             FROM imovel i
             JOIN endereco e ON i.endereco_idendereco = e.idendereco
             JOIN bairro   b ON e.bairro_idbairro = b.idbairro
             LEFT JOIN areaRisco a ON i.areaRisco_idareaRisco = a.idareaRisco
             WHERE i.idimovel = ?"
        );
        $stmt->execute([$id]);
        $imovel = $stmt->fetch();
        if (!$imovel) jsonErr('Nao encontrado', 'Imovel nao existe.', 404);

        // F7: a consulta exibe as famílias ativas e o histórico de vistorias e ocorrências
        $st = $pdo->prepare("SELECT idfamilia, nomeResponsavel FROM familia WHERE imovel_idimovel = ? AND ativo = 1 ORDER BY nomeResponsavel");
        $st->execute([$id]);
        $imovel['familias_ativas'] = $st->fetchAll();
        $st = $pdo->prepare(
            "SELECT v.idvistoria, v.data, v.motivo, v.nivelRisco, v.observacoes, u.nome AS tecnico_nome
             FROM vistoria v JOIN usuario u ON u.idusuario = v.tecnico_idtecnico
             WHERE v.imovel_idimovel = ? AND v.ativo = 1 ORDER BY v.data DESC, v.idvistoria DESC");
        $st->execute([$id]);
        $imovel['vistorias'] = $st->fetchAll();
        $st = $pdo->prepare(
            "SELECT o.idocorrencia, o.dataHora, o.tipoEvento, o.urgencia, o.status
             FROM ocorrenciaImovel oi JOIN ocorrencia o ON o.idocorrencia = oi.ocorrencia_idocorrencia
             WHERE oi.imovel_idimovel = ? ORDER BY o.dataHora DESC");
        $st->execute([$id]);
        $imovel['ocorrencias'] = $st->fetchAll();
        jsonOk($imovel, 'Imovel encontrado.');
    }

    $stmt = $pdo->query(
        "SELECT i.idimovel, i.tipoConstrucao, i.uso, i.situacao, i.ativo, i.areaRisco_idareaRisco,
                e.idendereco, e.logradouro, e.numero, e.complemento,
                b.idbairro, b.nome AS bairro_nome,
                a.codigo AS area_codigo,
                u.nome AS agente_nome
         FROM imovel i
         JOIN endereco e ON i.endereco_idendereco = e.idendereco
         JOIN bairro   b ON e.bairro_idbairro = b.idbairro
         LEFT JOIN areaRisco a ON i.areaRisco_idareaRisco = a.idareaRisco
         LEFT JOIN usuario u ON i.agente_idagente = u.idusuario
         ORDER BY b.nome ASC, e.logradouro ASC, e.numero ASC"
    );
    jsonOk($stmt->fetchAll(), 'Lista de imoveis.');
}

// ============================================================
// POST — criar imóvel
// ============================================================
if ($metodo === 'POST') {
    // F7: somente o agente cadastra imoveis
    $usuario = requirePerfil(['agente']);

    $body = readJsonBody();

    exigirCampo($body, 'endereco', 'Endereco');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'tipo', 'Tipo de construcao');
    exigirCampo($body, 'uso', 'Uso');

    $tipoBD = mapUI2BD('tipoConstrucao', $body['tipo']);
    $usoBD  = mapUI2BD('uso', $body['uso']);
    $situacao = $body['situacao'] ?? 'normal';
    if (!in_array($situacao, ['normal', 'monitorado', 'interditado'], true)) jsonErr('Situacao invalida', 'Use normal, monitorado ou interditado.', 422);
    $areaId = !empty($body['area']) ? (int) $body['area'] : null;
    // F7: a área de risco (opcional) deve ser do mesmo bairro do endereço e estar ativa
    if ($areaId) {
        $stAr = $pdo->prepare("SELECT bairro_idbairro, ativo FROM areaRisco WHERE idareaRisco = ?");
        $stAr->execute([$areaId]);
        $ar = $stAr->fetch();
        if (!$ar) jsonErr('Area invalida', 'A area de risco informada nao existe.', 422);
        if ((int) $ar['bairro_idbairro'] !== (int) $body['bairro']) jsonErr('Area invalida', 'A area de risco deve pertencer ao mesmo bairro do imovel.', 422);
        if ((int) $ar['ativo'] !== 1) jsonErr('Area invalida', 'A area de risco informada esta inativa.', 422);
    }

    try {
        $pdo->beginTransaction();

        // Inserir endereço
        $stmtE = $pdo->prepare(
            "INSERT INTO endereco (logradouro, CEP, numero, complemento, bairro_idbairro)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmtE->execute([
            $body['endereco'],
            '00000000',
            's/n',
            null,
            (int) $body['bairro'],
        ]);
        $enderecoId = (int) $pdo->lastInsertId();

        // Inserir imóvel
        $stmtI = $pdo->prepare(
            "INSERT INTO imovel
                (tipoConstrucao, uso, situacao, ativo,
                 endereco_idendereco, agente_idagente, areaRisco_idareaRisco)
             VALUES (?, ?, ?, 1, ?, ?, ?)"
        );
        $stmtI->execute([
            $tipoBD,
            $usoBD,
            $situacao,
            $enderecoId,
            $usuario['idusuario'],
            $areaId,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $pdo->commit();
        jsonOk(['idimovel' => $novoId], 'Imovel cadastrado com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar imovel');
    }
}

// ============================================================
// DELETE — inativar imóvel (soft delete)
// ============================================================
if ($metodo === 'DELETE') {
    requirePerfil(['agente']); // F7
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    // F7: imóvel com famílias ativas não pode ser inativado
    $st = $pdo->prepare("SELECT COUNT(*) FROM familia WHERE imovel_idimovel = ? AND ativo = 1");
    $st->execute([$id]);
    $qtd = (int) $st->fetchColumn();
    if ($qtd > 0) jsonErr('Imovel com familias', "Nao e possivel inativar: o imovel tem {$qtd} familia(s) ativa(s). Inative ou mude as familias antes.", 409);

    try {
        $stmt = $pdo->prepare("UPDATE imovel SET ativo = 0 WHERE idimovel = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Imovel nao existe.', 404);
        }
        jsonOk(null, 'Imovel inativado com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar imovel');
    }
}

// ============================================================
// PATCH — reativar imóvel (mesma regra de quem inativa: agente, F7)
// ============================================================
if ($metodo === 'PATCH') {
    requirePerfil(['agente']);
    reativarRegistro($pdo, 'imovel', 'idimovel', $id, 'Imovel');
}
// ============================================================
// PUT — alterar imóvel (F7: agente). A situação não é alterada aqui (F8).
// ============================================================
if ($metodo === 'PUT') {
    requirePerfil(['agente']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    $body = readJsonBody();
    exigirCampo($body, 'endereco', 'Endereco');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'tipo', 'Tipo de construcao');
    exigirCampo($body, 'uso', 'Uso');
    exigirCampo($body, 'situacao', 'Situacao');
    if (!in_array($body['situacao'], ['normal', 'monitorado', 'interditado'], true)) jsonErr('Situacao invalida', 'Use normal, monitorado ou interditado.', 422);
    $areaId = !empty($body['area']) ? (int) $body['area'] : null;
    // F7: a área de risco (opcional) deve ser do mesmo bairro do endereço e estar ativa
    if ($areaId) {
        $stAr = $pdo->prepare("SELECT bairro_idbairro, ativo FROM areaRisco WHERE idareaRisco = ?");
        $stAr->execute([$areaId]);
        $ar = $stAr->fetch();
        if (!$ar) jsonErr('Area invalida', 'A area de risco informada nao existe.', 422);
        if ((int) $ar['bairro_idbairro'] !== (int) $body['bairro']) jsonErr('Area invalida', 'A area de risco deve pertencer ao mesmo bairro do imovel.', 422);
        if ((int) $ar['ativo'] !== 1) jsonErr('Area invalida', 'A area de risco informada esta inativa.', 422);
    }
    $st = $pdo->prepare("SELECT endereco_idendereco FROM imovel WHERE idimovel = ?");
    $st->execute([$id]);
    $idEnd = $st->fetchColumn();
    if ($idEnd === false) jsonErr('Nao encontrado', 'Imovel nao existe.', 404);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE endereco SET logradouro = ?, bairro_idbairro = ? WHERE idendereco = ?")
            ->execute([$body['endereco'], (int) $body['bairro'], $idEnd]);
        $pdo->prepare("UPDATE imovel SET tipoConstrucao = ?, uso = ?, situacao = ?, areaRisco_idareaRisco = ? WHERE idimovel = ?")
            ->execute([mapUI2BD('tipoConstrucao', $body['tipo']), mapUI2BD('uso', $body['uso']), $body['situacao'], $areaId, $id]);
        $pdo->commit();
        jsonOk(null, 'Imovel atualizado com sucesso.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Alterar imovel');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);