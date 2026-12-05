<?php
/**
 * api/abrigos.php
 * CRUD de Abrigos.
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
            "SELECT a.*, e.logradouro, e.numero, e.CEP,
                    b.idbairro, b.nome AS bairro_nome,
                    u.nome AS gestor_nome
             FROM abrigo a
             JOIN endereco e ON a.endereco_idendereco = e.idendereco
             JOIN bairro b   ON e.bairro_idbairro = b.idbairro
             JOIN usuario u  ON a.gestor_idgestor = u.idusuario
             WHERE a.idabrigo = ?"
        );
        $stmt->execute([$id]);
        $abrigo = $stmt->fetch();
        if (!$abrigo) jsonErr('Nao encontrado', 'Abrigo nao existe.', 404);
        jsonOk($abrigo, 'Abrigo encontrado.');
    }

    $stmt = $pdo->query(
    "SELECT a.*, e.logradouro, e.numero,
            b.nome AS bairro_nome,
            u.nome AS gestor_nome
     FROM abrigo a
     JOIN endereco e ON a.endereco_idendereco = e.idendereco
     JOIN bairro b   ON e.bairro_idbairro = b.idbairro
     JOIN usuario u  ON a.gestor_idgestor = u.idusuario
     ORDER BY a.nome ASC"
);
    jsonOk($stmt->fetchAll(), 'Lista de abrigos.');
}

// ============================================================
// POST
// ============================================================
if ($metodo === 'POST') {
    $usuario = requireAuth();

    $body = readJsonBody();

    exigirCampo($body, 'nome', 'Nome');
    exigirCampo($body, 'tipo', 'Tipo');
    exigirCampo($body, 'capacidade', 'Capacidade');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'nomeResponsavel', 'Nome do responsavel');
    exigirCampo($body, 'telResponsavel', 'Telefone do responsavel');

    $tipoBD = mapUI2BD('tipoAbrigo', $body['tipo']);

    try {
        $pdo->beginTransaction();

        // Endereço genérico (o formulário atual não pede logradouro/CEP)
        $stmtE = $pdo->prepare(
            "INSERT INTO endereco (logradouro, CEP, numero, complemento, bairro_idbairro)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmtE->execute([
            $body['nome'], // usa o nome do abrigo como logradouro
            '00000000',
            's/n',
            null,
            (int) $body['bairro'],
        ]);
        $enderecoId = (int) $pdo->lastInsertId();

             // Descobre o idgestor do usuário logado (ou o primeiro gestor ativo)
        $idGestor = null;
        $stmtG = $pdo->prepare("SELECT idgestor FROM gestor WHERE idgestor = ? LIMIT 1");
        $stmtG->execute([$usuario['idusuario']]);
        $idGestor = $stmtG->fetchColumn();
        if (!$idGestor) {
            $stmtG = $pdo->query("SELECT idgestor FROM gestor WHERE ativo = 1 ORDER BY idgestor ASC LIMIT 1");
            $idGestor = $stmtG->fetchColumn();
        }
        if (!$idGestor) {
            throw new PDOException('Nenhum gestor cadastrado para vincular ao abrigo.');
        }

        $stmt = $pdo->prepare(
            "INSERT INTO abrigo
                (nome, tipo, capacidade, nomeResponsavel, telResponsavel,
                 ativo, endereco_idendereco, gestor_idgestor)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
        );
        $stmt->execute([
            $body['nome'],
            $tipoBD,
            (int) $body['capacidade'],
            $body['nomeResponsavel'],
            $body['telResponsavel'],
            $enderecoId,
            (int) $idGestor,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $pdo->commit();
        jsonOk(['idabrigo' => $novoId], 'Abrigo cadastrado com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar abrigo');
    }
}

// ============================================================
// DELETE
// ============================================================
if ($metodo === 'DELETE') {
    requireAuth();
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("UPDATE abrigo SET ativo = 0 WHERE idabrigo = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Abrigo nao existe.', 404);
        }
        jsonOk(null, 'Abrigo inativado com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar abrigo');
    }
}

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);