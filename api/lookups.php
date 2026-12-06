<?php
/**
 * api/lookups.php
 * Retorna listas de apoio para popular os <select> do frontend.
 */

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getPDO();
} catch (PDOException $e) {
    jsonErr('Conexao', 'Falha ao conectar.', 500);
}

requireAuth();

$tipo = $_GET['tipo'] ?? '';
$resultado = [];

if ($tipo === '' || $tipo === 'bairros') {
    $stmt = $pdo->query(
        "SELECT idbairro, nome, distrito, zona
         FROM bairro ORDER BY nome ASC"
    );
    $resultado['bairros'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'areas') {
    $stmt = $pdo->query(
        "SELECT a.idareaRisco, a.codigo, a.grau, a.ativo,
                b.idbairro, b.nome AS bairro_nome
         FROM areaRisco a
         JOIN bairro b ON a.bairro_idbairro = b.idbairro
         ORDER BY a.codigo ASC"
    );
    $resultado['areas'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'imoveis') {
    $stmt = $pdo->query(
        "SELECT i.idimovel, i.situacao, i.ativo, i.areaRisco_idareaRisco,
                e.idendereco, e.logradouro, e.numero, e.complemento,
                b.idbairro, b.nome AS bairro_nome
         FROM imovel i
         JOIN endereco e ON i.endereco_idendereco = e.idendereco
         JOIN bairro   b ON e.bairro_idbairro = b.idbairro
         ORDER BY b.nome ASC, e.logradouro ASC, e.numero ASC"
    );
    $resultado['imoveis'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'tecnicos') {
    $stmt = $pdo->query(
        "SELECT u.idusuario, u.nome
         FROM usuario u
         JOIN tecnico t ON t.idtecnico = u.idusuario
         WHERE u.ativo = 1 ORDER BY u.nome ASC"
    );
    $resultado['tecnicos'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'gestores') {
    $stmt = $pdo->query(
        "SELECT u.idusuario, u.nome
         FROM usuario u
         JOIN gestor g ON g.idgestor = u.idusuario
         WHERE u.ativo = 1 ORDER BY u.nome ASC"
    );
    $resultado['gestores'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'agentes') {
    $stmt = $pdo->query(
        "SELECT u.idusuario, u.nome
         FROM usuario u
         JOIN agente a ON a.idagente = u.idusuario
         WHERE u.ativo = 1 ORDER BY u.nome ASC"
    );
    $resultado['agentes'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'cidades') {
    $stmt = $pdo->query("SELECT idcidade, nome, UF FROM cidade ORDER BY nome ASC");
    $resultado['cidades'] = $stmt->fetchAll();
}

if ($tipo === '' || $tipo === 'tipologias') {
    $resultado['tipologias'] = [
        ['valor' => 'deslizamento_planar',   'rotulo' => 'Deslizamento planar'],
        ['valor' => 'queda_rolamento_blocos', 'rotulo' => 'Queda ou rolamento de blocos'],
        ['valor' => 'rastejo',               'rotulo' => 'Rastejo'],
        ['valor' => 'erosao',                'rotulo' => 'Erosão'],
        ['valor' => 'inundacao',             'rotulo' => 'Inundação'],
        ['valor' => 'enxurrada',             'rotulo' => 'Enxurrada'],
        ['valor' => 'corrida_detritos',      'rotulo' => 'Corrida de detritos'],
    ];
}

if ($tipo === '' || $tipo === 'sinais') {
    $resultado['sinais'] = [
        ['valor' => 'trincas_solo',             'rotulo' => 'Trincas no solo'],
        ['valor' => 'degraus_abatimento',       'rotulo' => 'Degraus de abatimento'],
        ['valor' => 'trincas_moradia_muro',     'rotulo' => 'Trincas em moradias ou muros'],
        ['valor' => 'arvores_postes_inclinados', 'rotulo' => 'Árvores ou postes inclinados'],
        ['valor' => 'cicatriz_deslizamento',    'rotulo' => 'Cicatriz de deslizamento'],
        ['valor' => 'feicao_erosiva',           'rotulo' => 'Feição erosiva'],
        ['valor' => 'proximidade_corrego',      'rotulo' => 'Proximidade de córrego'],
    ];
}

jsonOk($resultado, 'Lookups carregados.');