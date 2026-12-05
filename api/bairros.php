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
                c.nome AS cidade_nome, c.UF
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
    requireAuth();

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
// DELETE — só se não houver dependentes
// ============================================================
if ($metodo === 'DELETE') {
    requireAuth();
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM endereco WHERE bairro_idbairro = ?");
        $stmt->execute([$id]);
        $qtdEnderecos = (int) $stmt->fetchColumn();

        if ($qtdEnderecos > 0) {
            jsonErr('Bairro em uso', "Nao e possivel excluir: {$qtdEnderecos} endereco(s) usam este bairro.", 409);
        }

        $stmt = $pdo->prepare("DELETE FROM bairro WHERE idbairro = ?");
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Bairro nao existe.', 404);
        }
        jsonOk(null, 'Bairro excluido com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Excluir bairro');
    }
}

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);