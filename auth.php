<?php
/**
 * api/auth.php
 * Endpoints de autenticacao:
 *   POST ?action=login   { email, senha }  -> cria sessao
 *   POST ?action=logout                     -> encerra sessao
 *   GET  ?action=sessao                     -> retorna usuario logado
 */

require_once __DIR__ . '/../config/database.php';

$acao = $_GET['action'] ?? '';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------------------------------------------------------------
// LOGIN
// ---------------------------------------------------------------
if ($acao === 'login' && $metodo === 'POST') {
    $body = readJsonBody();

    exigirCampo($body, 'email', 'E-mail');
    exigirCampo($body, 'senha', 'Senha');
    validarEmail($body['email']);

    $email = trim($body['email']);
    $senha = (string) $body['senha'];

    try {
        $pdo = getPDO();

        $stmt = $pdo->prepare(
            "SELECT idusuario, email, senha, nome, ativo
             FROM usuario
             WHERE email = :email
             LIMIT 1"
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            jsonErr('Credenciais invalidas', 'E-mail ou senha incorretos.', 401);
        }
        if ((int)$user['ativo'] !== 1) {
            jsonErr('Usuario inativo', 'Sua conta esta desativada. Procure o gestor.', 403);
        }
        if (!password_verify($senha, $user['senha'])) {
            jsonErr('Credenciais invalidas', 'E-mail ou senha incorretos.', 401);
        }

        // Buscar perfis
        $perfis = [];
        foreach (['agente' => 'idagente', 'tecnico' => 'idtecnico', 'gestor' => 'idgestor'] as $tabela => $pk) {
            $s = $pdo->prepare("SELECT {$pk} FROM {$tabela} WHERE {$pk} = ?");
            $s->execute([$user['idusuario']]);
            if ($s->fetch()) {
                $perfis[] = $tabela;
            }
        }

        $_SESSION['usuario'] = [
            'idusuario' => (int) $user['idusuario'],
            'nome'      => $user['nome'],
            'email'     => $user['email'],
            'perfis'    => $perfis,
        ];

        jsonOk($_SESSION['usuario'], 'Login realizado com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Login');
    }
}

// ---------------------------------------------------------------
// LOGOUT
// ---------------------------------------------------------------
if ($acao === 'logout' && $metodo === 'POST') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    jsonOk(null, 'Sessao encerrada.');
}

// ---------------------------------------------------------------
// SESSAO ATUAL
// ---------------------------------------------------------------
if ($acao === 'sessao' && $metodo === 'GET') {
    if (empty($_SESSION['usuario'])) {
        jsonErr('Nao autenticado', 'Nenhuma sessao ativa.', 401);
    }
    jsonOk($_SESSION['usuario'], 'Sessao ativa.');
}

// ---------------------------------------------------------------
// ACAO INVALIDA
// ---------------------------------------------------------------
jsonErr('Acao invalida', "Acao '{$acao}' nao reconhecida para o metodo {$metodo}.", 400);

