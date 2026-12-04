<?php
// config/database.php

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL);

define('DB_HOST',    'localhost');
define('DB_PORT',    '3306');
define('DB_NAME',    'defesa_civil_cadastro');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'Falha na conexao com o banco.',
                'msg'   => 'Verifique se o MySQL esta rodando e as credenciais.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    return $pdo;
}

function jsonOk($data = null, string $msg = '', int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => $data, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonErr(string $error, string $msg = '', int $httpCode = 400): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $error, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        jsonErr('JSON invalido', 'Corpo da requisicao nao e JSON valido.', 400);
    }
    return $data;
}

function requireAuth(): array
{
    if (empty($_SESSION['usuario'])) {
        jsonErr('Nao autenticado', 'Faca login para acessar.', 401);
    }
    return $_SESSION['usuario'];
}

function requirePerfil(array $perfisExigidos): array
{
    $user = requireAuth();
    $perfis = $user['perfis'] ?? [];
    foreach ($perfisExigidos as $p) {
        if (in_array($p, $perfis, true)) return $user;
    }
    jsonErr('Acesso negado', 'Seu perfil nao tem permissao.', 403);
}

function enumMap(): array
{
    static $map = null;
    if ($map === null) {
        $map = [
            'grau' => ['Baixo'=>'baixo','Medio'=>'medio','Alto'=>'alto','Muito alto'=>'muito_alto'],
            'tipoConstrucao' => ['Alvenaria'=>'alvenaria','Madeira'=>'madeira','Mista'=>'mista','Outro'=>'outro'],
            'uso' => ['Residencial'=>'residencial','Comercial'=>'comercial','Misto'=>'misto'],
            'situacao' => ['Normal'=>'normal','Monitorado'=>'monitorado','Interditado'=>'interditado'],
            'motivo' => ['Rotina'=>'rotina','Solicitacao'=>'solicitacao','Ocorrencia'=>'ocorrencia'],
            'nivelRisco' => ['Sem risco'=>'sem_risco','Risco moderado'=>'risco_moderado','Risco iminente'=>'risco_iminente'],
            'tipoEvento' => [
                'Deslizamento planar'=>'deslizamento_planar',
                'Queda ou rolamento de blocos'=>'queda_rolamento_blocos',
                'Rastejo'=>'rastejo','Erosao'=>'erosao',
                'Inundacao'=>'inundacao','Enxurrada'=>'enxurrada',
                'Corrida de detritos'=>'corrida_detritos',
            ],
            'origem' => ['Telefone 199'=>'telefone_199','Presencial'=>'presencial','Orgao publico'=>'orgao_publico','Equipe em campo'=>'equipe_campo'],
            'urgencia' => ['Baixa'=>'baixa','Media'=>'media','Alta'=>'alta'],
            'statusOcorrencia' => ['Aberta'=>'aberta','Em atendimento'=>'em_atendimento','Encerrada'=>'encerrada'],
            'tipoAbrigo' => ['Escola'=>'escola','Ginasio'=>'ginasio','Igreja'=>'igreja','Centro comunitario'=>'centro_comunitario','Outro'=>'outro'],
            'sinal' => [
                'Trincas no solo'=>'trincas_solo',
                'Degraus de abatimento'=>'degraus_abatimento',
                'Trincas em moradias ou muros'=>'trincas_moradia_muro',
                'Arvores ou postes inclinados'=>'arvores_postes_inclinados',
                'Cicatriz de deslizamento'=>'cicatriz_deslizamento',
                'Feicao erosiva'=>'feicao_erosiva',
                'Proximidade de corrego'=>'proximidade_corrego',
            ],
            'tipologia' => [
                'Deslizamento planar'=>'deslizamento_planar',
                'Queda ou rolamento de blocos'=>'queda_rolamento_blocos',
                'Rastejo'=>'rastejo','Erosao'=>'erosao',
                'Inundacao'=>'inundacao','Enxurrada'=>'enxurrada',
                'Corrida de detritos'=>'corrida_detritos',
            ],
            'zona' => ['Urbana'=>'urbana','Rural'=>'rural'],
            'perfil' => ['Agente'=>'agente','Tecnico vistoriador'=>'tecnico','Gestor'=>'gestor'],
        ];
    }
    return $map;
}

function mapUI2BD(string $campo, $valor)
{
    $map = enumMap();
    if (!isset($map[$campo])) return $valor;
    return $map[$campo][$valor] ?? $valor;
}

function mapBD2UI(string $campo, $valor)
{
    $map = enumMap();
    if (!isset($map[$campo])) return $valor;
    $inv = array_flip($map[$campo]);
    return $inv[$valor] ?? $valor;
}

function exigirCampo(array $d, string $campo, string $rotulo = null): void
{
    $rotulo = $rotulo ?? $campo;
    if (!isset($d[$campo]) || trim((string)$d[$campo]) === '') {
        jsonErr('Campo obrigatorio', "O campo \"{$rotulo}\" e obrigatorio.", 422);
    }
}

function validarEmail(string $email): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonErr('E-mail invalido', 'Informe um e-mail valido.', 422);
    }
}

function validarCPF(string $cpf): string
{
    $l = preg_replace('/\D/', '', $cpf);
    if (strlen($l) !== 11) jsonErr('CPF invalido', 'CPF deve ter 11 digitos.', 422);
    return $l;
}

function validarCEP(string $cep): string
{
    $l = preg_replace('/\D/', '', $cep);
    if (strlen($l) !== 8) jsonErr('CEP invalido', 'CEP deve ter 8 digitos.', 422);
    return $l;
}

function tratarErroPDO(PDOException $e, string $contexto = ''): void
{
    $codigo = $e->getCode();
    $msg = 'Erro ao processar a operacao.';

    if ($codigo === '23000' || $codigo === 23000) {
        $det = $e->getMessage();
        if (stripos($det, 'Duplicate entry') !== false) {
            $msg = 'Ja existe um registro com este valor unico.';
        } elseif (stripos($det, 'foreign key constraint fails') !== false) {
            $msg = 'Registro referenciado nao existe ou esta em uso.';
        } elseif (stripos($det, 'cannot be null') !== false) {
            $msg = 'Um campo obrigatorio ficou vazio.';
        }
        jsonErr('Integridade', $msg, 409);
    }
    jsonErr('Erro no banco', $contexto ? "{$contexto}: {$msg}" : $msg, 500);
}