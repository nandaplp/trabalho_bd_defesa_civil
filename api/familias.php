<?php
/**
 * api/familias.php
 * CRUD de Famílias.
 *
 * GET    ?id=X -> retorna 1 família
 * GET          -> lista famílias
 * POST         -> cria família
 * DELETE ?id=X -> inativa família (soft delete)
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
// GET — listar ou buscar 1 família
// ============================================================
if ($metodo === 'GET') {
    requireAuth();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT f.*, i.idimovel, e.logradouro, e.numero,
                    b.nome AS bairro_nome
             FROM familia f
             JOIN imovel i   ON f.imovel_idimovel = i.idimovel
             JOIN endereco e ON i.endereco_idendereco = e.idendereco
             JOIN bairro b   ON e.bairro_idbairro = b.idbairro
             WHERE f.idfamilia = ?"
        );
        $stmt->execute([$id]);
        $familia = $stmt->fetch();
        if (!$familia) jsonErr('Nao encontrado', 'Familia nao existe.', 404);
        jsonOk($familia, 'Familia encontrada.');
    }

    $stmt = $pdo->query(
        "SELECT f.idfamilia, f.nomeResponsavel, f.CPFresponsavel,
                f.telefone, f.email, f.dataNascimento, f.ativo,
                i.idimovel, e.logradouro, e.numero,
                b.nome AS bairro_nome
         FROM familia f
         JOIN imovel i   ON f.imovel_idimovel = i.idimovel
         JOIN endereco e ON i.endereco_idendereco = e.idendereco
         JOIN bairro b   ON e.bairro_idbairro = b.idbairro
         ORDER BY f.nomeResponsavel ASC"
    );
    jsonOk($stmt->fetchAll(), 'Lista de familias.');
}

// ============================================================
// POST — criar família
// ============================================================
if ($metodo === 'POST') {
    $usuario = requireAuth();

    $body = readJsonBody();

    exigirCampo($body, 'imovel', 'Imovel');
    exigirCampo($body, 'nome', 'Nome do responsavel');
    exigirCampo($body, 'cpf', 'CPF');
    exigirCampo($body, 'dataNascimento', 'Data de nascimento');
    exigirCampo($body, 'telefone', 'Telefone');
    exigirCampo($body, 'email', 'E-mail');

    validarEmail($body['email']);
    $cpfLimpo = validarCPF($body['cpf']);

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO familia
                (email, nomeResponsavel, CPFresponsavel, telefone,
                 dataNascimento, ativo, imovel_idimovel, agente_idagente)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
        );
        $stmt->execute([
            $body['email'],
            $body['nome'],
            $cpfLimpo,
            $body['telefone'],
            $body['dataNascimento'],
            (int) $body['imovel'],
            $usuario['idusuario'],
        ]);
        $novoId = (int) $pdo->lastInsertId();
        jsonOk(['idfamilia' => $novoId], 'Familia cadastrada com sucesso.', 201);
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Cadastrar familia');
    }
}

// ============================================================
// DELETE — inativar família
// ============================================================
if ($metodo === 'DELETE') {
    requireAuth();
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("UPDATE familia SET ativo = 0 WHERE idfamilia = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Familia nao existe.', 404);
        }
        jsonOk(null, 'Familia inativada com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar familia');
    }
}

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);