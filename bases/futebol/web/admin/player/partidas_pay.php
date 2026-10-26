<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
requireProjectAuth();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Metodo invalido.');}
csrf_verify();
// Compatibility endpoint only: old links must never produce a second financial flow.
flash('error','O pagamento pela partida foi desativado. As cobrancas e os pagamentos sao gerenciados no Financeiro.');
redirect(PROJECT_URL.'/admin/player/partidas.php');
