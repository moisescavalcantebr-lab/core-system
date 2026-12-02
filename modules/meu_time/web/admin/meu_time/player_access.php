<?php
declare(strict_types=1);

function playerAreaRequire(PDO $pdo,bool $allowPasswordChange=false): array
{
    if(empty($_SESSION['project_user_id'])){header('Location: '.PROJECT_URL.'/admin/login.php');exit;}
    $q=$pdo->prepare('SELECT id,role,status,must_change_password FROM project_users WHERE id=? LIMIT 1');$q->execute([$_SESSION['project_user_id']]);$user=$q->fetch(PDO::FETCH_ASSOC);
    if(!$user||!in_array($user['role'],['PLAYER','FINANCE'],true)||($user['status']??'')!=='active'||!function_exists('footballPlanIsFree')||footballPlanIsFree()){
        http_response_code(403);exit('Acesso do jogador indisponível. Consulte a administração.');
    }
    $q=$pdo->prepare('SELECT * FROM players WHERE user_id=? ORDER BY id LIMIT 2');$q->execute([$user['id']]);$players=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($players)!==1||$players[0]['status']!=='active'){http_response_code(403);exit('Seu acesso precisa estar vinculado a um único jogador ativo.');}
    if(!$allowPasswordChange&&(int)($user['must_change_password']??0)===1){header('Location: '.PROJECT_URL.'/admin/change-password.php');exit;}
    return $players[0];
}
function playerAreaEscape(mixed $value): string{return htmlspecialchars((string)($value??''),ENT_QUOTES,'UTF-8');}
function playerAreaType(string $type): string{return ['friendly'=>'Amistoso','training'=>'Treino','championship'=>'Campeonato'][$type]??'Competição';}
function playerAreaStatus(array $match): string
{
    return ['scheduled'=>'Agendada','live'=>'Em andamento','review'=>'Aguardando conferência','finished'=>'Finalizada','canceled'=>'Cancelada'][$match['status']]??'Indisponível';
}
function playerAreaPublished(array $match): bool
{
    return ($match['preparation_state']??'')==='confirmed'||in_array($match['status'],['live','finished'],true)||($match['status']==='review'&&!empty($match['started_at']));
}
function playerAreaMatch(PDO $pdo,int $id): array
{
    $q=$pdo->prepare("SELECT m.*,c.name competition_name,c.type competition_type,c.context competition_context FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.id=? AND c.status IN ('active','finished') AND c.type IN ('friendly','training','championship')");$q->execute([$id]);$match=$q->fetch(PDO::FETCH_ASSOC);
    if(!$match){http_response_code(404);exit('Partida não encontrada.');}return $match;
}
function playerAreaCompetition(PDO $pdo,int $id): array
{
    $q=$pdo->prepare("SELECT * FROM competitions WHERE id=? AND status IN ('active','finished') AND type IN ('friendly','training','championship')");$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
    if(!$competition){http_response_code(404);exit('Competição não encontrada.');}return $competition;
}
function playerAreaRenderMatches(array $matches,int $playerId): void
{
    if(!$matches){echo '<p class="player-muted">Nenhuma partida nesta lista.</p>';return;}
    foreach($matches as$match): ?>
    <article class="player-match-card"><div><span class="player-eyebrow"><?= playerAreaEscape(playerAreaType($match['competition_type'])) ?> · <?= playerAreaEscape($match['competition_name']) ?></span><h3><?= playerAreaEscape($match['participant_a'].' × '.($match['participant_b']?:'Adversário')) ?></h3><p><?= !empty($match['match_date'])?playerAreaEscape(date('d/m/Y · H:i',strtotime($match['match_date']))):'Data a definir' ?> · <?= playerAreaEscape($match['venue']?:'Local a definir') ?></p></div>
    <div><span class="player-badge"><?= playerAreaEscape(playerAreaStatus($match)) ?></span><?php if(playerAreaPublished($match)): ?><p><?= ($match['own_lineup_status']??'')==='starter'?'Você está entre os titulares':(($match['own_lineup_status']??'')==='reserve'?'Você está no banco':'Você não está nesta escalação') ?></p><?php else: ?><p>Escalação aguardando publicação.</p><?php endif; ?>
    <?php if(in_array($match['status'],['live','finished'],true)&&$match['score_a']!==null&&$match['score_b']!==null): ?><strong class="player-score"><?= (int)$match['score_a'] ?> × <?= (int)$match['score_b'] ?></strong><?php endif; ?></div>
    <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/partidas_show.php?id=<?= (int)$match['id'] ?>">Ver partida</a></article>
    <?php endforeach;
}
function playerAreaRenderLineup(PDO $pdo,array $match,int $playerId): void
{
    if(!playerAreaPublished($match)){echo '<p>O administrador ainda não publicou a escalação desta partida.</p>';return;}
    $view=__DIR__.'/../player/lineup_field.php';
    if(!is_file($view)){echo '<p>A visualização da escalação não está disponível.</p>';return;}
    require $view;
}
function playerAreaFinish(string $title): void
{
    $content=ob_get_clean();ob_start();require __DIR__.'/player_appearance.php';$content.=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
}
