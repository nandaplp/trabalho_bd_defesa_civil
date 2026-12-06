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
            b.idbairro, b.nome AS bairro_nome,
            (SELECT COALESCE(SUM(c.qntPessoas), 0) FROM acolhimento c WHERE c.abrigo_idabrigo = a.idabrigo AND c.dataSaida IS NULL) AS ocupacao,
            a.capacidade - (SELECT COALESCE(SUM(c.qntPessoas), 0) FROM acolhimento c WHERE c.abrigo_idabrigo = a.idabrigo AND c.dataSaida IS NULL) AS vagas,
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
    // F10: somente o gestor cadastra abrigos
    $usuario = requirePerfil(['gestor']);

    $body = readJsonBody();

    exigirCampo($body, 'nome', 'Nome');
    exigirCampo($body, 'tipo', 'Tipo');
    exigirCampo($body, 'capacidade', 'Capacidade');
    exigirCampo($body, 'bairro', 'Bairro');
    exigirCampo($body, 'nomeResponsavel', 'Nome do responsavel');
    exigirCampo($body, 'telResponsavel', 'Telefone do responsavel');

    $capacidade = validarInteiro($body['capacidade'], 'Capacidade', 1); // sem negativos nem zero
    validarTelefone($body['telResponsavel'], 'Telefone do responsavel');
    $nomeAbrigo = trim($body['nome']); $bairroAbrigo = (int) $body['bairro'];
    // F10: não pode haver dois abrigos ativos com o mesmo nome no mesmo bairro
    $stDup = $pdo->prepare(
        "SELECT COUNT(*) FROM abrigo a JOIN endereco e ON e.idendereco = a.endereco_idendereco
         WHERE a.ativo = 1 AND LOWER(a.nome) = LOWER(?) AND e.bairro_idbairro = ? AND a.idabrigo <> ?");
    $stDup->execute([$nomeAbrigo, $bairroAbrigo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('Nome em uso', 'Nome: ja existe um abrigo ativo com este nome neste bairro.', 409);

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

        // O gestor responsavel e o proprio usuario logado
        $idGestor = (int) $usuario['idusuario'];

        $stmt = $pdo->prepare(
            "INSERT INTO abrigo
                (nome, tipo, capacidade, nomeResponsavel, telResponsavel,
                 ativo, endereco_idendereco, gestor_idgestor)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
        );
        $stmt->execute([
            $body['nome'],
            $tipoBD,
            $capacidade,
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
    requirePerfil(['gestor']); // F10
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    // F10: abrigo com famílias acolhidas não pode ser inativado
    $st = $pdo->prepare("SELECT COUNT(*) FROM acolhimento WHERE abrigo_idabrigo = ? AND dataSaida IS NULL");
    $st->execute([$id]);
    $qtd = (int) $st->fetchColumn();
    if ($qtd > 0) jsonErr('Abrigo ocupado', "Nao e possivel inativar: ha {$qtd} familia(s) acolhida(s) neste abrigo.", 409);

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

// ============================================================
// PATCH — reativar abrigo (mesma regra de quem inativa: gestor, F10)
// ============================================================
if ($metodo === 'PATCH') {
    requirePerfil(['gestor']);
    $st = $pdo->prepare("SELECT a.nome, e.bairro_idbairro FROM abrigo a JOIN endereco e ON e.idendereco = a.endereco_idendereco WHERE a.idabrigo = ?");
    $st->execute([$id]);
    $ab = $st->fetch();
    if ($ab) {
        $nomeAbrigo = $ab['nome']; $bairroAbrigo = (int) $ab['bairro_idbairro'];
    // F10: não pode haver dois abrigos ativos com o mesmo nome no mesmo bairro
    $stDup = $pdo->prepare(
        "SELECT COUNT(*) FROM abrigo a JOIN endereco e ON e.idendereco = a.endereco_idendereco
         WHERE a.ativo = 1 AND LOWER(a.nome) = LOWER(?) AND e.bairro_idbairro = ? AND a.idabrigo <> ?");
    $stDup->execute([$nomeAbrigo, $bairroAbrigo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('Nome em uso', 'Nome: ja existe um abrigo ativo com este nome neste bairro.', 409);
    }
    reativarRegistro($pdo, 'abrigo', 'idabrigo', $id, 'Abrigo');
}
// ============================================================
// PUT — alterar abrigo (F10: gestor)
// ============================================================
if ($metodo === 'PUT') {
    requirePerfil(['gestor']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    $body = readJsonBody();
    foreach (['nome' => 'Nome', 'tipo' => 'Tipo', 'capacidade' => 'Capacidade', 'bairro' => 'Bairro', 'nomeResponsavel' => 'Nome do responsavel', 'telResponsavel' => 'Telefone do responsavel'] as $c => $r) exigirCampo($body, $c, $r);
    $capacidade = validarInteiro($body['capacidade'], 'Capacidade', 1);
    validarTelefone($body['telResponsavel'], 'Telefone do responsavel');
    $nomeAbrigo = trim($body['nome']); $bairroAbrigo = (int) $body['bairro'];
    // F10: não pode haver dois abrigos ativos com o mesmo nome no mesmo bairro
    $stDup = $pdo->prepare(
        "SELECT COUNT(*) FROM abrigo a JOIN endereco e ON e.idendereco = a.endereco_idendereco
         WHERE a.ativo = 1 AND LOWER(a.nome) = LOWER(?) AND e.bairro_idbairro = ? AND a.idabrigo <> ?");
    $stDup->execute([$nomeAbrigo, $bairroAbrigo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('Nome em uso', 'Nome: ja existe um abrigo ativo com este nome neste bairro.', 409);
    // F10: a capacidade não pode ficar abaixo das pessoas acolhidas agora
    $st = $pdo->prepare("SELECT COALESCE(SUM(qntPessoas), 0) FROM acolhimento WHERE abrigo_idabrigo = ? AND dataSaida IS NULL");
    $st->execute([$id]);
    $acolhidos = (int) $st->fetchColumn();
    if ($capacidade < $acolhidos) jsonErr('Capacidade invalida', "Capacidade: ha {$acolhidos} pessoa(s) acolhida(s); a capacidade nao pode ser menor.", 422);
    $st = $pdo->prepare("SELECT endereco_idendereco FROM abrigo WHERE idabrigo = ?");
    $st->execute([$id]);
    $idEnd = $st->fetchColumn();
    if ($idEnd === false) jsonErr('Nao encontrado', 'Abrigo nao existe.', 404);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE endereco SET logradouro = ?, bairro_idbairro = ? WHERE idendereco = ?")->execute([$nomeAbrigo, $bairroAbrigo, $idEnd]);
        $pdo->prepare("UPDATE abrigo SET nome = ?, tipo = ?, capacidade = ?, nomeResponsavel = ?, telResponsavel = ? WHERE idabrigo = ?")
            ->execute([$nomeAbrigo, mapUI2BD('tipoAbrigo', $body['tipo']), $capacidade, $body['nomeResponsavel'], $body['telResponsavel'], $id]);
        $pdo->commit();
        jsonOk(null, 'Abrigo atualizado com sucesso.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Alterar abrigo');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);