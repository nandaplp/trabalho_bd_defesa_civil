<?php
/**
 * api/ocorrencias.php
 * CRUD de Ocorrências.
 *
 * GET    ?id=X -> retorna 1 ocorrência (com imóveis afetados)
 * GET          -> lista ocorrências
 * POST         -> cria ocorrência (transação)
 * DELETE ?id=X -> encerra ocorrência (status = encerrada)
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
// GET — listar ou buscar 1 ocorrência
// ============================================================
if ($metodo === 'GET') {
    requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT o.*, b.nome AS bairro_nome,
                    a.codigo AS area_codigo,
                    u.nome AS agente_nome
             FROM ocorrencia o
             JOIN bairro b ON o.bairro_idbairro = b.idbairro
             LEFT JOIN areaRisco a ON o.areaRisco_idareaRisco = a.idareaRisco
             LEFT JOIN usuario u ON o.agente_idagente = u.idusuario
             WHERE o.idocorrencia = ?"
        );
        $stmt->execute([$id]);
        $oc = $stmt->fetch();
        if (!$oc) jsonErr('Nao encontrado', 'Ocorrencia nao existe.', 404);

        // Imóveis afetados
        $stmt2 = $pdo->prepare(
            "SELECT oi.imovel_idimovel, e.logradouro, e.numero
             FROM ocorrenciaImovel oi
             JOIN imovel i   ON oi.imovel_idimovel = i.idimovel
             JOIN endereco e ON i.endereco_idendereco = e.idendereco
             WHERE oi.ocorrencia_idocorrencia = ?"
        );
        $stmt2->execute([$id]);
        $oc['imoveis_afetados'] = $stmt2->fetchAll();

        jsonOk($oc, 'Ocorrencia encontrada.');
    }

    $stmt = $pdo->query(
        "SELECT o.idocorrencia, o.dataHora, o.tipoEvento, o.origem,
                o.urgencia, o.status, o.descricao, o.areaRisco_idareaRisco,
                b.idbairro, b.nome AS bairro_nome,
                a.codigo AS area_codigo,
                u.nome AS agente_nome
         FROM ocorrencia o
         JOIN bairro b ON o.bairro_idbairro = b.idbairro
         LEFT JOIN areaRisco a ON o.areaRisco_idareaRisco = a.idareaRisco
         LEFT JOIN usuario u ON o.agente_idagente = u.idusuario
         ORDER BY (o.status = 'encerrada'), FIELD(o.urgencia, 'alta', 'media', 'baixa'),
                  o.dataHora DESC, o.idocorrencia DESC"
    );
    jsonOk($stmt->fetchAll(), 'Lista de ocorrencias.');
}

// ============================================================
// POST — criar ocorrência
// ============================================================
if ($metodo === 'POST') {
    // F9: somente o agente cadastra ocorrencias; tecnico e gestor so consultam
    $usuario = requirePerfil(['agente']);

    $body = readJsonBody();

    exigirCampo($body, 'dataHora', 'Data e hora');
    exigirCampo($body, 'tipoEvento', 'Tipo de evento');
    exigirCampo($body, 'urgencia', 'Urgencia');
    exigirCampo($body, 'bairro', 'Bairro');

    $dataHora = validarDataNaoFutura((string) $body['dataHora'], 'Data e hora', true);
    $tipoBD = mapUI2BD('tipoEvento', $body['tipoEvento']);
    $urgBD  = mapUI2BD('urgencia', $body['urgencia']);
    $origemBD = !empty($body['origem']) ? mapUI2BD('origem', $body['origem']) : null;
    $areaId = !empty($body['area']) ? (int) $body['area'] : null;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO ocorrencia
                (dataHora, tipoEvento, origem, urgencia, status, descricao,
                 bairro_idbairro, areaRisco_idareaRisco, agente_idagente)
             VALUES (?, ?, ?, ?, 'aberta', ?, ?, ?, ?)"
        );
        $stmt->execute([
            $dataHora,
            $tipoBD,
            $origemBD,
            $urgBD,
            $body['descricao'] ?? null,
            (int) $body['bairro'],
            $areaId,
            $usuario['idusuario'],
        ]);
        $novoId = (int) $pdo->lastInsertId();

        // Imóveis afetados (opcional)
        $imoveis = $body['imoveis_afetados'] ?? [];
        if (is_array($imoveis) && count($imoveis) > 0) {
            $stmtI = $pdo->prepare(
                "INSERT INTO ocorrenciaImovel (ocorrencia_idocorrencia, imovel_idimovel) VALUES (?, ?)"
            );
            foreach ($imoveis as $imId) {
                $stmtI->execute([$novoId, (int) $imId]);
            }
        }

        $pdo->commit();
        jsonOk(['idocorrencia' => $novoId], 'Ocorrencia cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar ocorrencia');
    }
}

// ============================================================
// DELETE — encerrar ocorrência (não apaga, muda status)
// ============================================================
if ($metodo === 'DELETE') {
    requirePerfil(['agente']); // F9
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("UPDATE ocorrencia SET status = 'encerrada' WHERE idocorrencia = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Ocorrencia nao existe.', 404);
        }
        jsonOk(null, 'Ocorrencia encerrada com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Encerrar ocorrencia');
    }
}

// ============================================================
// PATCH — alterar status da ocorrência (F9: agente)
// body: { "status": "aberta" | "em_atendimento" | "encerrada" }
// ============================================================
if ($metodo === 'PATCH') {
    requirePerfil(['agente']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    $body = readJsonBody();
    exigirCampo($body, 'status', 'Status');
    $status = mapUI2BD('statusOcorrencia', $body['status']);
    if (!in_array($status, ['aberta', 'em_atendimento', 'encerrada'], true)) {
        jsonErr('Status invalido', 'Use aberta, em_atendimento ou encerrada.', 422);
    }

    try {
        $stmt = $pdo->prepare("SELECT status FROM ocorrencia WHERE idocorrencia = ?");
        $stmt->execute([$id]);
        $atual = $stmt->fetchColumn();
        if ($atual === false) jsonErr('Nao encontrado', 'Ocorrencia nao existe.', 404);
        // F9: o status segue aberta -> em atendimento -> encerrada e não volta
        $ordem = ['aberta' => 0, 'em_atendimento' => 1, 'encerrada' => 2];
        if ($ordem[$status] <= $ordem[$atual]) {
            jsonErr('Status invalido', 'O status so pode avancar (aberta, em atendimento, encerrada); nao pode voltar nem repetir.', 422);
        }

        $pdo->prepare("UPDATE ocorrencia SET status = ? WHERE idocorrencia = ?")->execute([$status, $id]);
        jsonOk(['status' => $status], 'Status da ocorrencia atualizado.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Alterar status');
    }
}
// ============================================================
// PUT — alterar ocorrência (F9: agente). O status muda só pelo PATCH.
// ============================================================
if ($metodo === 'PUT') {
    requirePerfil(['agente']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    $body = readJsonBody();
    exigirCampo($body, 'dataHora', 'Data e hora');
    exigirCampo($body, 'tipoEvento', 'Tipo de evento');
    exigirCampo($body, 'urgencia', 'Urgencia');
    exigirCampo($body, 'bairro', 'Bairro');
    $dataHora = validarDataNaoFutura((string) $body['dataHora'], 'Data e hora', true);
    $tipoBD   = mapUI2BD('tipoEvento', $body['tipoEvento']);
    $urgBD    = mapUI2BD('urgencia', $body['urgencia']);
    $origemBD = !empty($body['origem']) ? mapUI2BD('origem', $body['origem']) : null;
    $areaId   = !empty($body['area']) ? (int) $body['area'] : null;

    $st = $pdo->prepare("SELECT status FROM ocorrencia WHERE idocorrencia = ?");
    $st->execute([$id]);
    $status = $st->fetchColumn();
    if ($status === false) jsonErr('Nao encontrado', 'Ocorrencia nao existe.', 404);
    if ($status === 'encerrada') jsonErr('Ocorrencia encerrada', 'Ocorrencia encerrada nao pode ser alterada.', 409);

    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "UPDATE ocorrencia SET dataHora = ?, tipoEvento = ?, origem = ?, urgencia = ?,
                    descricao = ?, bairro_idbairro = ?, areaRisco_idareaRisco = ?
             WHERE idocorrencia = ?"
        )->execute([$dataHora, $tipoBD, $origemBD, $urgBD, $body['descricao'] ?? null, (int) $body['bairro'], $areaId, $id]);

        // Imóveis afetados: substitui a lista
        $pdo->prepare("DELETE FROM ocorrenciaImovel WHERE ocorrencia_idocorrencia = ?")->execute([$id]);
        $imoveis = $body['imoveis_afetados'] ?? [];
        if (is_array($imoveis)) {
            $stI = $pdo->prepare("INSERT INTO ocorrenciaImovel (ocorrencia_idocorrencia, imovel_idimovel) VALUES (?, ?)");
            foreach (array_unique(array_map('intval', $imoveis)) as $imId) $stI->execute([$id, $imId]);
        }
        $pdo->commit();
        jsonOk(null, 'Ocorrencia atualizada com sucesso.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Alterar ocorrencia');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);