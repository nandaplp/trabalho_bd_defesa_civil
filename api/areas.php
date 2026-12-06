<?php
/**
 * api/areas.php
 * CRUD de Áreas de Risco.
 *
 * GET    ?id=X      -> retorna 1 área (com tipologias)
 * GET               -> retorna lista de áreas
 * POST              -> cria nova área (transação: areaRisco + areaTipologia)
 * PUT    ?id=X      -> atualiza área
 * DELETE ?id=X      -> inativa área (soft delete)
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
// GET — listar ou buscar 1 área
// ============================================================
if ($metodo === 'GET') {
    $usuario = requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT a.*, b.nome AS bairro_nome
             FROM areaRisco a
             JOIN bairro b ON a.bairro_idbairro = b.idbairro
             WHERE a.idareaRisco = ?"
        );
        $stmt->execute([$id]);
        $area = $stmt->fetch();
        if (!$area) jsonErr('Nao encontrado', 'Area de risco nao existe.', 404);

        $stmt2 = $pdo->prepare("SELECT tipologia FROM areaTipologia WHERE areaRisco_idareaRisco = ?");
        $stmt2->execute([$id]);
        $area['tipologias'] = $stmt2->fetchAll(PDO::FETCH_COLUMN);

        jsonOk($area, 'Area encontrada.');
    }

    $stmt = $pdo->query(
        "SELECT a.idareaRisco, a.codigo, a.descricao, a.grau,
                a.dataMapeamento, a.orgaoMapeamento, a.ativo,
                a.motivoInativacao,
                b.idbairro, b.nome AS bairro_nome,
                u.nome AS tecnico_nome
         FROM areaRisco a
         JOIN bairro  b ON a.bairro_idbairro = b.idbairro
         JOIN usuario u ON a.tecnico_idtecnico = u.idusuario
         ORDER BY a.codigo ASC"
    );
    $areas = $stmt->fetchAll();

    // Buscar tipologias de todas as áreas
    $stmtT = $pdo->query("SELECT areaRisco_idareaRisco, tipologia FROM areaTipologia");
    $mapaTip = [];
    foreach ($stmtT->fetchAll() as $row) {
        $mapaTip[$row['areaRisco_idareaRisco']][] = $row['tipologia'];
    }
    foreach ($areas as &$a) {
        $a['tipologias'] = $mapaTip[$a['idareaRisco']] ?? [];
    }
    unset($a);

    jsonOk($areas, 'Lista de areas.');
}

// ============================================================
// POST — criar nova área
// ============================================================
if ($metodo === 'POST') {
    // F5: somente o tecnico vistoriador gerencia areas de risco
    $usuario = requirePerfil(['tecnico']);

    $body = readJsonBody();

    exigirCampo($body, 'codigo', 'Codigo');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'grau', 'Grau de risco');
    exigirCampo($body, 'data', 'Data do mapeamento');
    exigirCampo($body, 'orgao', 'Orgao responsavel');
    exigirCampo($body, 'descricao', 'Descricao');

    $tipologias = $body['tipologias'] ?? [];
    if (!is_array($tipologias) || count($tipologias) === 0) {
        jsonErr('Campo obrigatorio', 'Selecione pelo menos um tipo de risco.', 422);
    }

    // Regra: a data do mapeamento não pode ser futura
    $dataMap = DateTime::createFromFormat('!Y-m-d', (string) $body['data']);
    if (!$dataMap || $dataMap->format('Y-m-d') !== $body['data']) {
        jsonErr('Data invalida', 'Informe a data do mapeamento no formato AAAA-MM-DD.', 422);
    }
    if ($dataMap > new DateTime('today')) {
        jsonErr('Data invalida', 'A data do mapeamento nao pode ser futura.', 422);
    }

    $grauBD = mapUI2BD('grau', $body['grau']);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO areaRisco
                (codigo, descricao, grau, dataMapeamento, orgaoMapeamento,
                 ativo, bairro_idbairro, tecnico_idtecnico)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
        );
        $stmt->execute([
            $body['codigo'],
            $body['descricao'],
            $grauBD,
            $body['data'],
            $body['orgao'],
            (int) $body['bairro'],
            $usuario['idusuario'],
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $stmtT = $pdo->prepare(
            "INSERT INTO areaTipologia (tipologia, areaRisco_idareaRisco) VALUES (?, ?)"
        );
        foreach ($tipologias as $tip) {
            $stmtT->execute([mapUI2BD('tipologia', $tip), $novoId]);
        }

        // Imóveis vinculados à nova área (opcional): só imóveis ativos,
        // do mesmo bairro da área e que ainda não pertencem a outra área.
        $imoveis = $body['imoveis'] ?? [];
        if (!is_array($imoveis)) $imoveis = [];
        $imoveis = array_values(array_unique(array_map('intval', $imoveis)));
        if (count($imoveis) > 0) {
            $stmtV = $pdo->prepare(
                "UPDATE imovel i
                 JOIN endereco e ON e.idendereco = i.endereco_idendereco
                 SET i.areaRisco_idareaRisco = ?
                 WHERE i.idimovel = ? AND i.ativo = 1
                   AND i.areaRisco_idareaRisco IS NULL
                   AND e.bairro_idbairro = ?"
            );
            foreach ($imoveis as $idImovel) {
                $stmtV->execute([$novoId, $idImovel, (int) $body['bairro']]);
                if ($stmtV->rowCount() !== 1) {
                    $pdo->rollBack();
                    jsonErr('Imovel invalido', "O imovel {$idImovel} nao pode ser vinculado (inativo, de outro bairro ou ja ligado a outra area).", 422);
                }
            }
        }

        $pdo->commit();

        jsonOk(['idareaRisco' => $novoId, 'imoveis_vinculados' => count($imoveis)], 'Area de risco cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar area');
    }
}

// ============================================================
// PUT — editar área
// ============================================================
if ($metodo === 'PUT') {
    $usuario = requirePerfil(['tecnico']); // F5
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    $body = readJsonBody();
    exigirCampo($body, 'codigo', 'Codigo');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'grau', 'Grau de risco');
    exigirCampo($body, 'data', 'Data do mapeamento');
    exigirCampo($body, 'orgao', 'Orgao responsavel');
    exigirCampo($body, 'descricao', 'Descricao');

    $tipologias = $body['tipologias'] ?? [];
    if (!is_array($tipologias) || count($tipologias) === 0) {
        jsonErr('Campo obrigatorio', 'Selecione pelo menos um tipo de risco.', 422);
    }

    // Regra: a data do mapeamento não pode ser futura
    $dataMap = DateTime::createFromFormat('!Y-m-d', (string) $body['data']);
    if (!$dataMap || $dataMap->format('Y-m-d') !== $body['data']) {
        jsonErr('Data invalida', 'Informe a data do mapeamento no formato AAAA-MM-DD.', 422);
    }
    if ($dataMap > new DateTime('today')) {
        jsonErr('Data invalida', 'A data do mapeamento nao pode ser futura.', 422);
    }

    $grauBD = mapUI2BD('grau', $body['grau']);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "UPDATE areaRisco SET
                codigo = ?, descricao = ?, grau = ?, dataMapeamento = ?,
                orgaoMapeamento = ?, bairro_idbairro = ?
             WHERE idareaRisco = ?"
        );
        $stmt->execute([
            $body['codigo'],
            $body['descricao'],
            $grauBD,
            $body['data'],
            $body['orgao'],
            (int) $body['bairro'],
            $id,
        ]);

        $pdo->prepare("DELETE FROM areaTipologia WHERE areaRisco_idareaRisco = ?")->execute([$id]);

        $stmtT = $pdo->prepare(
            "INSERT INTO areaTipologia (tipologia, areaRisco_idareaRisco) VALUES (?, ?)"
        );
        foreach ($tipologias as $tip) {
            $stmtT->execute([mapUI2BD('tipologia', $tip), $id]);
        }

        $pdo->commit();
        jsonOk(null, 'Area de risco atualizada com sucesso.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Editar area');
    }
}

// ============================================================
// DELETE — inativar área (soft delete)
// ============================================================
if ($metodo === 'DELETE') {
    $usuario = requirePerfil(['tecnico']); // F5
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    $body = readJsonBody();
    $motivo = $body['motivo'] ?? 'Area inativada pelo usuario.';

    try {
        $stmt = $pdo->prepare(
            "UPDATE areaRisco SET ativo = 0, motivoInativacao = ? WHERE idareaRisco = ?"
        );
        $stmt->execute([$motivo, $id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Area nao existe.', 404);
        }
        jsonOk(null, 'Area de risco inativada com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar area');
    }
}

// ============================================================
// PATCH — reativar área (mesma regra de quem inativa: técnico, F5)
// ============================================================
if ($metodo === 'PATCH') {
    requirePerfil(['tecnico']);
    reativarRegistro($pdo, 'areaRisco', 'idareaRisco', $id, 'Area de risco', ', motivoInativacao = NULL');
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);