<?php
/**
 * api/test-conexao.php
 * Endpoint TEMPORARIO para validar conexao + coerencia do DML.
 */

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getPDO();
} catch (PDOException $e) {
    jsonErr('Conexao', 'Falha ao conectar.', 500);
}

$tabelasEsperadas = [
    'cidade'             => 1,
    'bairro'             => 120,
    'endereco'           => 151,
    'usuario'            => 151,
    'agente'             => 100,
    'tecnico'            => 101,
    'gestor'             => 100,
    'areaRisco'          => 110,
    'areaTipologia'      => 145,
    'imovel'             => 100,
    'familia'            => 115,
    'ocorrencia'         => 110,
    'ocorrenciaImovel'   => 111,
    'vistoria'           => 135,
    'sinalInstabilidade' => 130,
    'abrigo'             => 100,
    'acolhimento'        => 111,
];

$contagens = [];
foreach ($tabelasEsperadas as $tabela => $esperado) {
    $stmt = $pdo->query("SELECT COUNT(*) AS total FROM `{$tabela}`");
    $total = (int) $stmt->fetchColumn();
    $contagens[$tabela] = [
        'esperado' => $esperado,
        'obtido'   => $total,
        'ok'       => $total === $esperado,
    ];
}

$validacoes = [];

$sql = "SELECT COUNT(*) FROM ocorrencia o
        JOIN areaRisco a ON o.areaRisco_idareaRisco = a.idareaRisco
        WHERE o.bairro_idbairro <> a.bairro_idbairro";
$qtd = (int) $pdo->query($sql)->fetchColumn();
$validacoes['P1_ocorrencia_bairro_coerente'] = [
    'descricao' => 'Ocorrencias com area de risco de bairro diferente',
    'esperado'  => 0, 'obtido' => $qtd, 'ok' => $qtd === 0,
];

$sql = "SELECT COUNT(*) FROM vistoria
        WHERE motivo = 'ocorrencia' AND ocorrencia_idocorrencia IS NULL";
$qtd = (int) $pdo->query($sql)->fetchColumn();
$validacoes['P2_vistoria_ocorrencia_obrigatoria'] = [
    'descricao' => 'Vistorias de ocorrencia sem referencia',
    'esperado'  => 0, 'obtido' => $qtd, 'ok' => $qtd === 0,
];

$sql = "SELECT COUNT(*) FROM imovel i
        JOIN endereco e ON i.endereco_idendereco = e.idendereco
        JOIN areaRisco a ON i.areaRisco_idareaRisco = a.idareaRisco
        WHERE e.bairro_idbairro <> a.bairro_idbairro";
$qtd = (int) $pdo->query($sql)->fetchColumn();
$validacoes['P3_imovel_area_bairro_coerente'] = [
    'descricao' => 'Imoveis com area de risco de bairro diferente',
    'esperado'  => 0, 'obtido' => $qtd, 'ok' => $qtd === 0,
];

$sql = "SELECT COUNT(*) FROM (
            SELECT familia_idfamilia
            FROM acolhimento
            WHERE dataSaida IS NULL
            GROUP BY familia_idfamilia
            HAVING COUNT(*) > 1
        ) AS t";
$qtd = (int) $pdo->query($sql)->fetchColumn();
$validacoes['P4_acolhimento_sem_duplicidade'] = [
    'descricao' => 'Familias com mais de um acolhimento aberto',
    'esperado'  => 0, 'obtido' => $qtd, 'ok' => $qtd === 0,
];

$stmt = $pdo->prepare("SELECT idusuario, email, nome, ativo FROM usuario WHERE email = ?");
$stmt->execute(['agente@teste.com']);
$userTeste = $stmt->fetch();

$tudoOk = true;
foreach ($contagens as $c)  { if (!$c['ok']) $tudoOk = false; }
foreach ($validacoes as $v) { if (!$v['ok']) $tudoOk = false; }

jsonOk([
    'conexao'       => 'OK',
    'banco'         => DB_NAME,
    'servidor'      => DB_HOST . ':' . DB_PORT,
    'php_version'   => PHP_VERSION,
    'contagens'     => $contagens,
    'validacoes'    => $validacoes,
    'usuario_teste' => $userTeste ?: null,
    'tudo_ok'       => $tudoOk,
], $tudoOk ? 'Conexao e coerencia OK.' : 'Conexao OK, mas ha divergencias.');