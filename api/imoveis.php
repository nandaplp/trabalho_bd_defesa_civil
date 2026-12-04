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
        jsonOk($imovel, 'Imovel encontrado.');
    }

    $stmt = $pdo->query(
        "SELECT i.idimovel, i.tipoConstrucao, i.uso, i.situacao, i.ativo,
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
    $usuario = requireAuth();

    $body = readJsonBody();

    exigirCampo($body, 'endereco', 'Endereco');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'tipo', 'Tipo de construcao');
    exigirCampo($body, 'uso', 'Uso');

    $tipoBD = mapUI2BD('tipoConstrucao', $body['tipo']);
    $usoBD  = mapUI2BD('uso', $body['uso']);
    $areaId = !empty($body['area']) ? (int) $body['area'] : null;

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
             VALUES (?, ?, 'normal', 1, ?, ?, ?)"
        );
        $stmtI->execute([
            $tipoBD,
            $usoBD,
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
    requireAuth();
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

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

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);