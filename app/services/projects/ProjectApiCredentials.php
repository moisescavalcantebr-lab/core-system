<?php
declare(strict_types=1);

final class ProjectApiCredentials
{
    public function __construct(private PDO $pdo){}

    public function issue(int $projectId,#[SensitiveParameter] string $existing=''): string
    {
        if(!$this->pdo->inTransaction())throw new LogicException('Emissão exige transação e bloqueio do projeto.');
        $stmt=$this->pdo->prepare('SELECT token_hash,revoked FROM core_project_api_credentials WHERE project_id=? FOR UPDATE');$stmt->execute([$projectId]);$current=$stmt->fetch(PDO::FETCH_ASSOC);
        if($current){
            if(!(int)$current['revoked']&&preg_match('/^mpw_[a-f0-9]{64}$/D',$existing)&&hash_equals($current['token_hash'],hash('sha256',$existing)))return $existing;
            throw new RuntimeException('Credencial do projeto exige recuperação ou rotação administrativa.');
        }
        $token='mpw_'.bin2hex(random_bytes(32));
        $this->pdo->prepare('INSERT INTO core_project_api_credentials(project_id,token_hash,created_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$projectId,hash('sha256',$token)]);
        return $token;
    }

    public function authorize(int $projectId,#[SensitiveParameter] string $key,#[SensitiveParameter] string $legacy=''): bool
    {
        if($projectId<1||$key===''||strlen($key)>256)return false;
        $stmt=$this->pdo->prepare('SELECT token_hash,revoked FROM core_project_api_credentials WHERE project_id=?');$stmt->execute([$projectId]);$current=$stmt->fetch(PDO::FETCH_ASSOC);
        if($current)return !(int)$current['revoked']&&hash_equals($current['token_hash'],hash('sha256',$key));
        // Transitional compatibility only for projects that have not been migrated.
        return $legacy!==''&&hash_equals($legacy,$key);
    }

    public function revoke(int $projectId): void
    {
        $this->pdo->prepare('UPDATE core_project_api_credentials SET revoked=1 WHERE project_id=?')->execute([$projectId]);
    }
}
