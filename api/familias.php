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
/**
 * NF 03.1: CPF e telefone do responsavel so sao visiveis para agente e gestor.
 */
function protegerDadosFamilia(array $f, array $usuario): array
{
    if (!temPerfil($usuario, ['agente', 'gestor'])) {
        $f['CPFresponsavel'] = null;
        $f['telefone']       = null;
    }
    return $f;
}

if ($metodo === 'GET') {
    $usuario = requireAuth();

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
        jsonOk(protegerDadosFamilia($familia, $usuario), 'Familia encontrada.');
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
    $familias = array_map(fn($f) => protegerDadosFamilia($f, $usuario), $stmt->fetchAll());
    jsonOk($familias, 'Lista de familias.');
}

// ============================================================
// POST — criar família
// ============================================================
if ($metodo === 'POST') {
    // F3: somente o agente cadastra familias
    $usuario = requirePerfil(['agente']);

    $body = readJsonBody();

    exigirCampo($body, 'imovel', 'Imovel');
    exigirCampo($body, 'nome', 'Nome do responsavel');
    exigirCampo($body, 'cpf', 'CPF');
    exigirCampo($body, 'dataNascimento', 'Data de nascimento');
    exigirCampo($body, 'telefone', 'Telefone');
    exigirCampo($body, 'email', 'E-mail');

    validarEmail($body['email']);
    $cpfLimpo = validarCPF($body['cpf']);
    validarTelefone($body['telefone']);
    validarDataNaoFutura((string) $body['dataNascimento'], 'Data de nascimento');
    // F3: o mesmo responsável não pode estar em duas famílias ativas
    $stDup = $pdo->prepare("SELECT COUNT(*) FROM familia WHERE CPFresponsavel = ? AND ativo = 1 AND idfamilia <> ?");
    $stDup->execute([$cpfLimpo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('CPF em uso', 'CPF: este responsavel ja esta em outra familia ativa.', 409);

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
    requirePerfil(['agente']); // F3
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

// ============================================================
// PATCH — reativar família (mesma regra de quem inativa: agente, F3)
// ============================================================
if ($metodo === 'PATCH') {
    requirePerfil(['agente']);
    $st = $pdo->prepare("SELECT CPFresponsavel FROM familia WHERE idfamilia = ?");
    $st->execute([$id]);
    $cpfLimpo = (string) $st->fetchColumn();
    // F3: o mesmo responsável não pode estar em duas famílias ativas
    $stDup = $pdo->prepare("SELECT COUNT(*) FROM familia WHERE CPFresponsavel = ? AND ativo = 1 AND idfamilia <> ?");
    $stDup->execute([$cpfLimpo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('CPF em uso', 'CPF: este responsavel ja esta em outra familia ativa.', 409);
    reativarRegistro($pdo, 'familia', 'idfamilia', $id, 'Familia');
}
// ============================================================
// PUT — alterar família (F3: agente)
// ============================================================
if ($metodo === 'PUT') {
    requirePerfil(['agente']);
    if ($id <= 0) jsonErr('ID invalido', 'Informe ?id=X.', 400);
    $body = readJsonBody();
    foreach (['imovel' => 'Imovel', 'nome' => 'Nome do responsavel', 'cpf' => 'CPF', 'dataNascimento' => 'Data de nascimento', 'telefone' => 'Telefone', 'email' => 'E-mail'] as $c => $r) exigirCampo($body, $c, $r);
    validarEmail($body['email']);
    $cpfLimpo = validarCPF($body['cpf']);
    validarTelefone($body['telefone']);
    validarDataNaoFutura((string) $body['dataNascimento'], 'Data de nascimento');
    // F3: o mesmo responsável não pode estar em duas famílias ativas
    $stDup = $pdo->prepare("SELECT COUNT(*) FROM familia WHERE CPFresponsavel = ? AND ativo = 1 AND idfamilia <> ?");
    $stDup->execute([$cpfLimpo, $id]);
    if ((int) $stDup->fetchColumn() > 0) jsonErr('CPF em uso', 'CPF: este responsavel ja esta em outra familia ativa.', 409);
    try {
        $st = $pdo->prepare("UPDATE familia SET imovel_idimovel = ?, nomeResponsavel = ?, CPFresponsavel = ?, dataNascimento = ?, telefone = ?, email = ? WHERE idfamilia = ?");
        $st->execute([(int) $body['imovel'], $body['nome'], $cpfLimpo, $body['dataNascimento'], $body['telefone'], $body['email'], $id]);
        jsonOk(null, 'Familia atualizada com sucesso.');
    } catch (PDOException $e) {
        tratarErroPDO($e, 'Alterar familia');
    }
}
jsonErr('Metodo nao suportado', "Metodo {$metodo} nao permitido.", 405);