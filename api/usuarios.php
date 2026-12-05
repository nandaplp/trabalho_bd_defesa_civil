<?php
/**
 * api/usuarios.php
 * CRUD de Usuários (com endereço e especialização).
 *
 * GET    ?id=X -> retorna 1 usuário (com perfis)
 * GET          -> lista usuários
 * POST         -> cria usuário (transação: endereco + usuario + perfil)
 * DELETE ?id=X -> inativa usuário (soft delete: ativo = 0)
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
    requirePerfil(['gestor']);

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "SELECT u.*, e.logradouro, e.numero, e.CEP, e.complemento,
                    b.idbairro, b.nome AS bairro_nome
             FROM usuario u
             JOIN endereco e ON u.endereco_idendereco = e.idendereco
             JOIN bairro b   ON e.bairro_idbairro = b.idbairro
             WHERE u.idusuario = ?"
        );
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        if (!$user) jsonErr('Nao encontrado', 'Usuario nao existe.', 404);

        $user['perfis'] = [];
        foreach (['agente' => 'idagente', 'tecnico' => 'idtecnico', 'gestor' => 'idgestor'] as $tab => $pk) {
            $s = $pdo->prepare("SELECT {$pk} FROM {$tab} WHERE {$pk} = ?");
            $s->execute([$id]);
            if ($s->fetch()) $user['perfis'][] = $tab;
        }
        jsonOk($user, 'Usuario encontrado.');
    }

    $stmt = $pdo->query(
        "SELECT u.idusuario, u.nome, u.email, u.CPF, u.matricula,
                u.telefone, u.ativo,
                e.logradouro, e.numero,
                b.nome AS bairro_nome
         FROM usuario u
         JOIN endereco e ON u.endereco_idendereco = e.idendereco
         JOIN bairro b   ON e.bairro_idbairro = b.idbairro
         ORDER BY u.nome ASC"
    );
    $users = $stmt->fetchAll();

    // Perfis
    $stmtP = $pdo->query("SELECT 'agente' AS tipo, idagente AS id FROM agente
                          UNION ALL SELECT 'tecnico', idtecnico FROM tecnico
                          UNION ALL SELECT 'gestor', idgestor FROM gestor");
    $mapaPerfis = [];
    foreach ($stmtP->fetchAll() as $row) {
        $mapaPerfis[$row['id']][] = $row['tipo'];
    }
    foreach ($users as &$u) {
        $u['perfis'] = $mapaPerfis[$u['idusuario']] ?? [];
    }
    unset($u);

    jsonOk($users, 'Lista de usuarios.');
}

// ============================================================
// POST
// ============================================================
if ($metodo === 'POST') {
    requirePerfil(['gestor']);

    $body = readJsonBody();

    exigirCampo($body, 'nome', 'Nome');
    exigirCampo($body, 'email', 'E-mail');
    exigirCampo($body, 'cpf', 'CPF');
    exigirCampo($body, 'matricula', 'Matricula');
    exigirCampo($body, 'telefone', 'Telefone');
    exigirCampo($body, 'senha', 'Senha');
    exigirCampo($body, 'perfil', 'Perfil');
    exigirCampo($body, 'logradouro', 'Logradouro');
    exigirCampo($body, 'numero', 'Numero');
    exigirCampo($body, 'cep', 'CEP');
    exigirCampo($body, 'bairro', 'Bairro');

    validarEmail($body['email']);
    $cpfLimpo = validarCPF($body['cpf']);
    $cepLimpo = validarCEP($body['cep']);

    if (strlen($body['senha']) < 8) {
        jsonErr('Senha fraca', 'A senha deve ter pelo menos 8 caracteres.', 422);
    }

    $perfilBD = mapUI2BD('perfil', $body['perfil']);

    try {
        $pdo->beginTransaction();

        // 1. Endereço
        $stmtE = $pdo->prepare(
            "INSERT INTO endereco (logradouro, CEP, numero, complemento, bairro_idbairro)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmtE->execute([
            $body['logradouro'],
            $cepLimpo,
            $body['numero'],
            $body['complemento'] ?? null,
            (int) $body['bairro'],
        ]);
        $enderecoId = (int) $pdo->lastInsertId();

        // 2. Usuário
        $stmtU = $pdo->prepare(
            "INSERT INTO usuario
                (email, senha, CPF, matricula, telefone, nome, ativo, endereco_idendereco)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)"
        );
        $stmtU->execute([
            $body['email'],
            password_hash($body['senha'], PASSWORD_BCRYPT),
            $cpfLimpo,
            $body['matricula'],
            $body['telefone'],
            $body['nome'],
            $enderecoId,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        // 3. Especialização
        $tabelasPerfil = ['agente' => 'idagente', 'tecnico' => 'idtecnico', 'gestor' => 'idgestor'];
        if (isset($tabelasPerfil[$perfilBD])) {
            $tab = $perfilBD;
            $pk = $tabelasPerfil[$perfilBD];
            $stmtP = $pdo->prepare("INSERT INTO {$tab} ({$pk}) VALUES (?)");
            $stmtP->execute([$novoId]);
        }

        $pdo->commit();
        jsonOk(['idusuario' => $novoId], 'Usuario cadastrado com sucesso.', 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        tratarErroPDO($e, 'Cadastrar usuario');
    }
}

// ============================================================
// DELETE — soft delete
// ============================================================
if ($metodo === 'DELETE') {
    requirePerfil(['gestor']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);

    try {
        $stmt = $pdo->prepare("UPDATE usuario SET ativo = 0 WHERE idusuario = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            jsonErr('Nao encontrado', 'Usuario nao existe.', 404);
        }
        jsonOk(null, 'Usuario inativado com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Inativar usuario');
    }
}

jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);