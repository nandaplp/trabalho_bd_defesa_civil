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
                o.urgencia, o.status, o.descricao,
                b.idbairro, b.nome AS bairro_nome,
                a.codigo AS area_codigo,
                u.nome AS agente_nome
         FROM ocorrencia o
         JOIN bairro b ON o.bairro_idbairro = b.idbairro
         LEFT JOIN areaRisco a ON o.areaRisco_idareaRisco = a.idareaRisco
         LEFT JOIN usuario u ON o.agente_idagente = u.idusuario
         ORDER BY o.dataHora DESC, o.idocorrencia DESC"
    );
    jsonOk($stmt->fetchAll(), 'Lista de ocorrencias.');
}

// ============================================================
// POST — criar ocorrência
// ============================================================
if ($metodo === 'POST') {
    $usuario = requireAuth();

    $body = readJsonBody();

    exigirCampo($body, 'dataHora', 'Data e hora');
    exigirCampo($body, 'tipoEvento', 'Tipo de evento');
    exigirCampo($body, 'urgencia', 'Urgencia');
    exigirCampo($body, 'bairro', 'Bairro');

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
            $body['dataHora'],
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
    requireAuth();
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

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);