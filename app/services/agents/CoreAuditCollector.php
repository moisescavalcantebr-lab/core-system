<?php
declare(strict_types=1);

/** Fixed observations only: no arbitrary paths, source excerpts, log bodies or SQL. */
final class CoreAuditCollector
{
    public function __construct(private string $root, private array $config) {}

    private function source(string $relative): string
    {
        $root = realpath($this->root);
        $path = $this->root . '/' . $relative;
        $real = realpath($path);
        if (!$root || !$real || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) throw new RuntimeException('audit_source_unavailable');
        $cursor = $this->root;
        foreach (explode('/', $relative) as $part) {
            $cursor .= '/' . $part;
            if (is_link($cursor)) throw new RuntimeException('audit_source_unavailable');
        }
        if (!is_file($real) || filesize($real) > 524288) throw new RuntimeException('audit_source_unavailable');
        $value = file_get_contents($real);
        if ($value === false) throw new RuntimeException('audit_source_unavailable');
        return $value;
    }

    public function collect(): array
    {
        $findings = [];
        $probe = function (string $id, string $path, string $marker, string $severity, string $title, string $recommendation) use (&$findings): void {
            try { $source = $this->source($path); }
            catch (RuntimeException $e) {
                $findings[] = ['id'=>$id,'severity'=>'MEDIO','certainty'=>'pendente','title'=>'Fonte indisponível para esta verificação','path'=>$path,'line'=>null,'recommendation'=>'Validar o arquivo e repetir o diagnóstico.'];
                return;
            }
            $position = strpos($source, $marker);
            $findings[] = ['id'=>$id,'severity'=>$position===false?'BAIXO':$severity,'certainty'=>$position===false?'pendente':'comprovado',
                'title'=>$position===false?'Padrão conhecido não encontrado; exige revisão manual':$title,'path'=>$path,
                'line'=>$position===false?null:substr_count(substr($source,0,$position),"\n")+1,
                'recommendation'=>$position===false?'A ausência do padrão não comprova que o risco foi eliminado.':$recommendation];
        };
        $core = $this->config['db'] ?? [];
        $project = $this->config['project_db'] ?? [];
        $known = is_string($core['user'] ?? null) && ($core['user'] ?? '') !== '' && is_string($project['user'] ?? null) && ($project['user'] ?? '') !== ''
            && is_string($core['host']??null) && $core['host']!=='' && is_string($project['host']??null) && $project['host']!=='';
        $shared = $known && $core['user'] === $project['user'] && ($core['host'] ?? null) === ($project['host'] ?? null);
        $findings[] = ['id'=>'db_identity','severity'=>$shared?'ALTO':'MEDIO','certainty'=>$known?'comprovado':'pendente',
            'title'=>$shared?'Core e projetos usam a mesma identidade de banco na configuração':($known?'Core e projetos usam identidades diferentes; privilégios ainda não validados':'Identidades de banco exigem validação dos privilégios efetivos'),
            'path'=>'env/env.production.php','line'=>null,
            'recommendation'=>'Separar credencial de runtime do Core, provisionamento e cada projeto; validar GRANTs antes de rotacionar. Nenhum valor de credencial foi coletado.'];
        $probe('project_database_identity','app/services/projects/ProjectDatabaseService.php',"'CREATE USER '",'BAIXO',
            'Provisionamento dispõe de criação de conta exclusiva por projeto',
            'Confirmar a migração das instâncias existentes e testar negações de acesso cruzado. A presença do serviço não comprova que todas as contas foram migradas.');
        $probe('global_api_key','app/services/projects/ProjectInstaller.php',"'core_api_key'   => \$key",'BAIXO',
            'Instalador grava a credencial emitida por projeto nos metadados',
            'Conferir o escopo e a revogação na API. A compatibilidade legada só deve permanecer para instâncias ainda não migradas.');
        $probe('local_core_bridge','app/services/projects/templates/project_local_tokens.php',"'/env/env.production.php'",'ALTO',
            'Template de acesso local carrega a configuração privada do Core',
            'Revisar a ponte local antes de ampliar privilégios: preferir serviço com escopo por projeto. A presença no template não comprova quais instâncias o utilizam.');
        $probe('core_session','app/helpers/session.php',"'path' => '/'",'MEDIO',
            'Cookie da sessão do Core tem caminho raiz',
            'Validar colisões de nomes e cookies nas bases antes de separar sessões ou origens. Este indicador sozinho não comprova acesso indevido.');
        $probe('internal_directories','.htaccess','RewriteRule (^|/)(?:env|storage|docker|cron|docs|scripts|tmp|output|_backups|_deploy)', 'BAIXO',
            'Regras Apache de bloqueio de diretórios internos estão presentes',
            'Confirmar sua aplicação na hospedagem e no proxy. Presença da regra não substitui teste HTTP.');
        return ['version'=>1,'generated_at'=>gmdate('c'),'scope'=>'Core: credenciais e isolamento',
            'limitations'=>['Não consulta dados de usuários, GRANTs, arquivos env, logs, bases ou projetos.',
                'Compara somente a identidade de banco já carregada pelo Core, sem exportar seus valores.',
                'Verificações estáticas e limitadas; não constituem auditoria completa ou prova de exploração.'],
            'findings'=>$findings];
    }
}
