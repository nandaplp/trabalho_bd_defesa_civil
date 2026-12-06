<?php
/**
 * api/bairros.php
 * CRUD de Bairros.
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
// GET
// ============================================================
if ($metodo === 'GET') {
    requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT b.*, c.nome AS cidade_nome, c.UF
             FROM bairro b
             JOIN cidade c ON b.cidade_idcidade = c.idcidade
             WHERE b.idbairro = ?"
        );
        $stmt->execute([$id]);
        $bairro = $stmt->fetch();
        if (!$bairro) jsonErr('Nao encontrado', 'Bairro nao existe.', 404);
        jsonOk($bairro, 'Bairro encontrado.');
    }

    $stmt = $pdo->query(
        "SELECT b.idbairro, b.nome, b.distrito, b.zona,
                c.nome AS cidade_nome, c.UF,
                (SELECT COUNT(*) FROM endereco e WHERE e.bairro_idbairro = b.idbairro)
              + (SELECT COUNT(*) FROM areaRisco a WHERE a.bairro_idbairro = b.idbairro)
              + (SELECT COUNT(*) FROM ocorrencia o WHERE o.bairro_idbairro = b.idbairro) AS vinculos
         FROM bairro b
         JOIN cidade c ON b.cidade_idcidade = c.idcidade
         ORDER BY b.nome ASC"
    );
    jsonOk($stmt->fetchAll(), 'Lista de bairros.');
}

// ============================================================
// POST
// ============================================================
if ($metodo === 'POST') {
    requirePerfil(['gestor']); // F4: somente o gestor gerencia bairros

    $body = readJsonBody();

    exigirCampo($body, 'nome', 'Nome');
    exigirCampo($body, 'distrito', 'Distrito');
    exigirCampo($body, 'zona', 'Zona');

    $zonaBD = mapUI2BD('zona', $body['zona']);

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO bairro (nome, distrito, zona, cidade_idcidade)
             VALUES (?, ?, ?, 1)"
        );
        $stmt->execute([
            $body['nome'],
            $body['distrito'],
            $zonaBD,
        ]);
        $novoId = (int) $pdo->lastInsertId();
        jsonOk(['idbairro' => $novoId], 'Bairro cadastrado com sucesso.', 201);
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Cadastrar bairro');
    }
}

// ============================================================
// PUT — alterar bairro (F4: gestor)
// ============================================================
if ($metodo === 'PUT') {
    requirePerfil(['gestor']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    $body = readJsonBody();
    exigirCampo($body, 'nome', 'Nome');
    exigirCampo($body, 'distrito', 'Distrito');
    exigirCampo($body, 'zona', 'Zona');
    try {
        $st = $pdo->prepare("UPDATE bairro SET nome = ?, distrito = ?, zona = ? WHERE idbairro = ?");
        $st->execute([trim($body['nome']), trim($body['distrito']), mapUI2BD('zona', $body['zona']), $id]);
        jsonOk(null, 'Bairro atualizado com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Alterar bairro');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);