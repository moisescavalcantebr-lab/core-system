<?php
declare(strict_types=1);
function matchContributionRuntime(PDO $pdo): bool
{
    if(!is_file(PROJECT_PATH.'/modules/financeiro_futebol/module.json')||!is_file(__DIR__.'/../financeiro/time_match_payment_helpers.php'))return false;
    require_once __DIR__.'/../financeiro/helpers.php';return financeTeamEnabled();
}
function matchContributionPrepare(PDO $pdo,array $input): ?array
{
    if(!array_key_exists('contribution_mode',$input))return null;
    if(!matchContributionRuntime($pdo)){
        if(($input['contribution_mode']??'none')!=='none')throw new DomainException('Ative o Financeiro do time para configurar uma contribuição.');
        return null;
    }
    financeTeamEnsureSchema($pdo);return financeTeamMatchContributionInput($pdo,$input);
}
