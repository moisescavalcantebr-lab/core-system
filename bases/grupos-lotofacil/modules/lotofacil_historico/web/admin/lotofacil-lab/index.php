<?php
declare(strict_types=1);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
requireProjectAdmin();
if ((projectUser()['status'] ?? '') !== 'active') {
    http_response_code(403);
    exit('Acesso negado.');
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
header('Cache-Control: no-store');

require APP_PATH . '/lotofacil-lab/dashboard_data.php';
require APP_PATH . '/lotofacil-lab/virtual_engine.php';
if ($method === 'POST') {
    if (!lotStartActive($project) || !is_string($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        exit('Acesso negado.');
    }
    csrf_verify();
    $target = filter_var($_POST['concurso'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
    try {
        $mode = $_POST['modo'] ?? null;
        $rawCutoff = $_POST['corte'] ?? '';
        $manual = $_POST['dezenas'] ?? '';
        if (!$target || !is_string($mode) || !is_string($rawCutoff) || !is_string($manual)) {
            throw new DomainException('Confira o concurso e os dados enviados.');
        }
        $cutoff = $rawCutoff === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $rawCutoff,
            new DateTimeZone('America/Sao_Paulo'));
        if ($cutoff === false || ($cutoff && $cutoff->format('Y-m-d\TH:i') !== $rawCutoff)) {
            throw new DomainException('Informe o horário oficial de corte no horário de Brasília.');
        }
        $count = $mode === 'manual' ? 1 : filter_var($_POST['quantidade'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 20]]);
        if (!$count) {
            throw new DomainException('Informe de 1 a 20 cartelas.');
        }
        lotVirtualGenerate($pdo, $target, $cutoff, $count, $mode, $manual);
        flash('success', $count === 1 ? 'Cartela virtual salva.' : "$count cartelas virtuais salvas.");
    } catch (DomainException $exception) {
        flash('error', $exception->getMessage());
    } catch (Throwable $exception) {
        error_log('Laboratório Lotofácil: falha na geração virtual.');
        flash('error', 'Não foi possível salvar as cartelas virtuais.');
    }
    redirect(PROJECT_URL . '/admin/lotofacil-lab/index.php?aba=cartelas' . ($target ? '&concurso=' . $target : ''));
}
$tabs = ['estatisticas' => 'Estatísticas', 'evolucao' => 'Evolução de Parâmetros',
    'backtesting' => 'Backtesting', 'desempenho' => 'Desempenho Comparativo', 'cartelas' => 'Cartelas'];
$tab = $_GET['aba'] ?? '';
$tab = is_string($tab) && isset($tabs[$tab]) ? $tab : 'estatisticas';
$title = 'Laboratório Lotofácil';
ob_start();
try {
    $coverage = $pdo->query('SELECT COUNT(*) AS total, MAX(contest_number) AS latest, MAX(drawn_on) AS drawn_on
        FROM lot_official_results')->fetch(PDO::FETCH_ASSOC);
    $next = (int) $coverage['latest'] + 1;
    require APP_PATH . '/lotofacil-lab/dashboard_comparison.php';
    $data = match ($tab) {
        'evolucao' => lotDashboardEvolution($pdo, $_GET),
        'desempenho' => lotDashboardPerformance($pdo, $_GET),
        'backtesting' => lotDashboardBacktesting($pdo, $_GET),
        'cartelas' => lotDashboardTickets($pdo, $_GET) + ['generation' => lotDashboardGeneration($pdo, $next, lotStartActive($project))],
        default => lotDashboardStatistics($pdo, $_GET) + [
            'ficha' => lotDashboardContestIndicators($pdo, $_GET, (int) $coverage['latest']),
        ],
    };
    require APP_PATH . '/lotofacil-lab/dashboard_view.php';
} catch (PDOException | JsonException $exception) {
    error_log('Laboratório Lotofácil: consulta indisponível.');
    http_response_code(503);
    echo '<p class="c-card" role="status">Dados do laboratório indisponíveis. Verifique a instalação do módulo.</p>';
}
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
