<?php
/**
 * api/painel.php
 * Retorna os indicadores (KPIs) e as últimas ocorrências para o dashboard.
 */

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getPDO();
} catch (PDOException $e) {
    jsonErr('Conexao', 'Falha ao conectar.', 500);
}

requireAuth();

try {
    // 1. Ocorrências abertas — a tabela ocorrencia NÃO tem coluna ativo
    $ocorrenciasAbertas = (int) $pdo->query(
        "SELECT COUNT(*) FROM ocorrencia
         WHERE status IN ('aberta', 'em_atendimento')"
    )->fetchColumn();

    // 2. Imóveis interditados
    $imoveisInterditados = (int) $pdo->query(
        "SELECT COUNT(*) FROM imovel
         WHERE situacao = 'interditado' AND ativo = 1"
    )->fetchColumn();

    // 3. Imóveis monitorados
    $imoveisMonitorados = (int) $pdo->query(
        "SELECT COUNT(*) FROM imovel
         WHERE situacao = 'monitorado' AND ativo = 1"
    )->fetchColumn();

    // 4. Vagas em abrigos (soma das capacidades dos ativos)
    $vagasAbrigos = (int) $pdo->query(
        "SELECT COALESCE(SUM(capacidade), 0) FROM abrigo WHERE ativo = 1"
    )->fetchColumn();

    // 5. Últimas 5 ocorrências (com bairro)
    $stmt = $pdo->query(
        "SELECT o.idocorrencia, o.dataHora, o.tipoEvento, o.urgencia, o.status,
                b.nome AS bairro_nome
         FROM ocorrencia o
         JOIN bairro b ON o.bairro_idbairro = b.idbairro
         ORDER BY o.dataHora DESC
         LIMIT 5"
    );
    $ultimas = $stmt->fetchAll();

    jsonOk([
        'kpis' => [
            'ocorrencias_abertas'   => $ocorrenciasAbertas,
            'imoveis_interditados'  => $imoveisInterditados,
            'imoveis_monitorados'   => $imoveisMonitorados,
            'vagas_abrigos'         => $vagasAbrigos,
        ],
        'ultimas_ocorrencias' => $ultimas,
    ], 'Painel carregado.');
} catch (PDOException $e) {
    tratarErroPDO($e, 'Carregar painel');
}