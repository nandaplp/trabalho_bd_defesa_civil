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

// NF 01.3: encerra a sessão após 30 minutos sem uso
const SESSAO_TIMEOUT = 1800;
if (!empty($_SESSION['usuario'])) {
    if (isset($_SESSION['ultimo_acesso']) && time() - $_SESSION['ultimo_acesso'] > SESSAO_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['sessao_expirada'] = true;
    } else {
        $_SESSION['ultimo_acesso'] = time();
    }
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
        $expirou = !empty($_SESSION['sessao_expirada']);
        jsonErr($expirou ? 'Sessao expirada' : 'Nao autenticado',
                $expirou ? 'Sua sessao expirou apos 30 minutos sem uso. Entre novamente.' : 'Faca login para acessar.', 401);
    }
    // F1: usuário inativado durante a sessão perde o acesso na hora
    $st = getPDO()->prepare("SELECT ativo FROM usuario WHERE idusuario = ?");
    $st->execute([$_SESSION['usuario']['idusuario']]);
    if ((int) $st->fetchColumn() !== 1) {
        $_SESSION = [];
        jsonErr('Usuario inativo', 'Sua conta foi desativada. Procure o gestor.', 401);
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

/**
 * Indica se o usuario possui ALGUM dos perfis informados
 * (um usuario pode acumular agente, tecnico e gestor).
 */
function temPerfil(array $user, array $perfis): bool
{
    return count(array_intersect($perfis, $user['perfis'] ?? [])) > 0;
}

function enumMap(): array
{
    static $map = null;
    if ($map === null) {
        $map = [
            'grau' => ['Baixo'=>'baixo','Médio'=>'medio','Alto'=>'alto','Muito alto'=>'muito_alto'],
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
    // Aceita só 11 dígitos, com ou sem a máscara 000.000.000-00
    if (!preg_match('/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/', trim($cpf))) {
        jsonErr('CPF invalido', 'CPF deve ter exatamente 11 digitos.', 422);
    }
    return preg_replace('/\D/', '', $cpf);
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
            // NF 02.1: indica qual campo está duplicado
            $campos = ['email' => 'E-mail', 'cpf' => 'CPF', 'matricula' => 'Matricula', 'codigo' => 'Codigo', 'nome' => 'Nome'];
            $msg = 'Ja existe um registro com este valor unico.';
            if (preg_match("/for key '(?:[^.']+\.)?([^']+)'/i", $det, $mm)) {
                $chave = strtolower(preg_replace('/_UNIQUE$/i', '', $mm[1]));
                if (isset($campos[$chave])) $msg = "{$campos[$chave]} ja cadastrado: informe outro valor.";
            }
        } elseif (stripos($det, 'foreign key constraint fails') !== false) {
            $msg = 'Registro referenciado nao existe ou esta em uso.';
        } elseif (stripos($det, 'cannot be null') !== false) {
            $msg = 'Um campo obrigatorio ficou vazio.';
        }
        jsonErr('Integridade', $msg, 409);
    }
    jsonErr('Erro no banco', $contexto ? "{$contexto}: {$msg}" : $msg, 500);
}

/**
 * Garante um número inteiro, sem sinal negativo, maior ou igual a $minimo.
 */
function validarInteiro($valor, string $rotulo, int $minimo = 0): int
{
    $txt = trim((string) $valor);
    if (!preg_match('/^\d+$/', $txt) || (int) $txt < $minimo) {
        jsonErr('Valor invalido', "O campo \"{$rotulo}\" deve ser um numero inteiro maior ou igual a {$minimo}.", 422);
    }
    return (int) $txt;
}

/**
 * Telefone: só dígitos (aceita máscara com parênteses, espaço e hífen), 10 ou 11 dígitos.
 */
function validarTelefone(string $tel, string $rotulo = 'Telefone'): string
{
    $tel = trim($tel);
    if (!preg_match('/^\(?\d[\d\s()\-]*$/', $tel)) {
        jsonErr('Telefone invalido', "O campo \"{$rotulo}\" aceita apenas numeros.", 422);
    }
    $l = preg_replace('/\D/', '', $tel);
    if (strlen($l) < 10 || strlen($l) > 11) {
        jsonErr('Telefone invalido', "O campo \"{$rotulo}\" deve ter 10 ou 11 digitos.", 422);
    }
    return $l;
}

/**
 * Reativa um registro inativado (ativo = 1).
 * $extraSet permite limpar colunas junto, ex.: ", motivoInativacao = NULL".
 */
function reativarRegistro(PDO $pdo, string $tabela, string $colunaId, int $id, string $rotulo, string $extraSet = ''): void
{
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    try {
        $stmt = $pdo->prepare("SELECT ativo FROM `{$tabela}` WHERE `{$colunaId}` = ?");
        $stmt->execute([$id]);
        $ativo = $stmt->fetchColumn();
        if ($ativo === false) jsonErr('Nao encontrado', "{$rotulo} nao existe.", 404);
        if ((int) $ativo === 1) jsonErr('Ja ativo', "Este registro ({$rotulo}) ja esta ativo.", 409);

        $pdo->prepare("UPDATE `{$tabela}` SET ativo = 1{$extraSet} WHERE `{$colunaId}` = ?")->execute([$id]);
        jsonOk(null, "Registro reativado com sucesso ({$rotulo}).");
    } catch (PDOException $e) {
        tratarErroPDO($e, "Reativar {$rotulo}");
    }
}

/**
 * Data (AAAA-MM-DD) ou data e hora (AAAA-MM-DD HH:MM / AAAA-MM-DDTHH:MM) válida e não futura.
 */
function validarDataNaoFutura(string $valor, string $rotulo, bool $comHora = false): string
{
    $v = str_replace('T', ' ', trim($valor));
    $fmt = $comHora ? (strlen($v) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s') : 'Y-m-d';
    $d = DateTime::createFromFormat('!' . $fmt, $v);
    if (!$d || $d->format($fmt) !== $v) jsonErr('Data invalida', "O campo \"{$rotulo}\" esta em formato invalido.", 422);
    if ($d > new DateTime($comHora ? 'now' : 'today')) jsonErr('Data invalida', "O campo \"{$rotulo}\" nao pode ser uma data futura.", 422);
    return $d->format($comHora ? 'Y-m-d H:i:s' : 'Y-m-d');
}

/**
 * F8: recalcula a situação do imóvel pela vistoria ATIVA mais recente.
 *  - risco iminente -> interditado
 *  - risco moderado -> monitorado (se o imóvel estiver normal)
 *  - sem risco      -> normal
 * Deve ser chamada dentro da mesma transação que grava a vistoria (NF 08.1).
 */
function atualizarSituacaoImovel(PDO $pdo, int $idImovel): void
{
    $st = $pdo->prepare(
        "SELECT nivelRisco FROM vistoria
         WHERE imovel_idimovel = ? AND ativo = 1
         ORDER BY data DESC, idvistoria DESC LIMIT 1"
    );
    $st->execute([$idImovel]);
    $parecer = $st->fetchColumn();
    if ($parecer === false) return; // sem vistoria ativa: mantém a situação

    $st = $pdo->prepare("SELECT situacao FROM imovel WHERE idimovel = ? FOR UPDATE");
    $st->execute([$idImovel]);
    $atual = $st->fetchColumn();

    $nova = $atual;
    if ($parecer === 'risco_iminente') $nova = 'interditado';
    elseif ($parecer === 'sem_risco') $nova = 'normal';
    elseif ($parecer === 'risco_moderado' && $atual === 'normal') $nova = 'monitorado';

    if ($nova !== $atual) {
        $pdo->prepare("UPDATE imovel SET situacao = ? WHERE idimovel = ?")->execute([$nova, $idImovel]);
    }
}
