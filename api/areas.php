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
                a.latitude, a.longitude,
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
    $usuario = requireAuth();
    if (!in_array('tecnico', $usuario['perfis'], true) && !in_array('gestor', $usuario['perfis'], true)) {
        jsonErr('Acesso negado', 'Apenas tecnicos ou gestores podem cadastrar areas.', 403);
    }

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

       $grauBD = mapUI2BD('grau', $body['grau']);

    $latitude  = isset($body['latitude'])  && $body['latitude']  !== '' ? (float) $body['latitude']  : null;
    $longitude = isset($body['longitude']) && $body['longitude'] !== '' ? (float) $body['longitude'] : null;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO areaRisco
                (codigo, descricao, grau, dataMapeamento, orgaoMapeamento,
                 ativo, bairro_idbairro, tecnico_idtecnico,
                 latitude, longitude)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $body['codigo'],
            $body['descricao'],
            $grauBD,
            $body['data'],
            $body['orgao'],
            (int) $body['bairro'],
            $usuario['idusuario'],
            $latitude,
            $longitude,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $stmtT = $pdo->prepare(
            "INSERT INTO areaTipologia (tipologia, areaRisco_idareaRisco) VALUES (?, ?)"
        );
        foreach ($tipologias as $tip) {
            $stmtT->execute([mapUI2BD('tipologia', $tip), $novoId]);
        }

        $pdo->commit();

        jsonOk(['idareaRisco' => $novoId], 'Area de risco cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar area');
    }
}

// ============================================================
// PUT — editar área
// ============================================================
if ($metodo === 'PUT') {
    $usuario = requireAuth();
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

       $grauBD = mapUI2BD('grau', $body['grau']);

    $latitude  = isset($body['latitude'])  && $body['latitude']  !== '' ? (float) $body['latitude']  : null;
    $longitude = isset($body['longitude']) && $body['longitude'] !== '' ? (float) $body['longitude'] : null;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "UPDATE areaRisco SET
                codigo = ?, descricao = ?, grau = ?, dataMapeamento = ?,
                orgaoMapeamento = ?, bairro_idbairro = ?,
                latitude = ?, longitude = ?
             WHERE idareaRisco = ?"
        );
        $stmt->execute([
            $body['codigo'],
            $body['descricao'],
            $grauBD,
            $body['data'],
            $body['orgao'],
            (int) $body['bairro'],
            $latitude,
            $longitude,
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
    $usuario = requireAuth();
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

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);