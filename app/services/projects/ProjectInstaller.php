<?php
declare(strict_types=1);
require_once __DIR__.'/../system/ProjectDatabaseConfig.php';
require_once __DIR__.'/ProjectApiCredentials.php';
require_once __DIR__.'/../system/ProjectPrivateFile.php';

class ProjectInstaller
{
    public static function generateConfig(
        string $projectPath,
        array $project,
        PDO $pdo
    ): void {
        self::writeConfig($projectPath, $project,$pdo);
    }

    public static function syncFromDatabase(
        PDO $pdo,
        int $projectId
    ): void {

        $stmt = $pdo->prepare("
            SELECT p.*,
                   pl.name AS plan_name,
                   COALESCE(pp.billing_cycle, pl.billing_cycle) AS billing_cycle
            FROM projects p
            LEFT JOIN plans pl ON pl.id = p.plan_id
            LEFT JOIN plan_prices pp ON pp.id = p.plan_price_id
            WHERE p.id = :id
            LIMIT 1
        ");

        $stmt->execute(['id' => $projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$project) {
            throw new RuntimeException('Projeto não encontrado.');
        }

        if (empty($project['path'])) {
            throw new RuntimeException('Projeto sem path.');
        }

        $projectPath = ROOT_PATH . '/' . ltrim($project['path'], '/');

        self::writeConfig($projectPath, $project,$pdo);
    }

    public static function syncInstalledModulesFromBase(PDO $pdo, int $projectId): array
    {
        $stmt = $pdo->prepare("
            SELECT p.*, b.slug AS base_slug
            FROM projects p
            INNER JOIN bases b ON b.id = p.base_id
            WHERE p.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$project || empty($project['path']) || empty($project['base_slug'])) {
            return [];
        }

        if(function_exists('coreIsProduction')&&coreIsProduction())BaseLifecycleService::assertUpdatesAllowed($pdo,(int)$project['base_id']);
        $projectPath = ROOT_PATH . '/' . ltrim((string)$project['path'], '/');
        $baseModulesPath = BASES_PATH . '/' . $project['base_slug'] . '/modules';

        if (!is_dir($projectPath) || !is_dir($baseModulesPath)) {
            return [];
        }

        $projectPdo = self::projectPdo($projectPath);
        $synced = [];

        foreach (scandir($baseModulesPath) ?: [] as $moduleSlug) {
            if ($moduleSlug === '.' || $moduleSlug === '..') {
                continue;
            }

            $modulePath = $baseModulesPath . '/' . $moduleSlug;
            $manifestPath = $modulePath . '/module.json';

            if (!is_dir($modulePath) || !is_file($manifestPath)) {
                continue;
            }

            $manifest = json_decode((string)file_get_contents($manifestPath), true);

            if (!is_array($manifest)) {
                continue;
            }

            self::recursiveCopy($modulePath, $projectPath . '/modules/' . $moduleSlug);

            foreach (($manifest['copy'] ?? []) as $copy) {
                if (!is_array($copy)) {
                    continue;
                }

                $from = trim((string)($copy['from'] ?? ''), '/');
                $to = trim((string)($copy['to'] ?? ''), '/');

                if ($from === '' || $to === '' || str_contains($from, '..') || str_contains($to, '..')) {
                    continue;
                }

                $sourcePath = $modulePath . '/' . $from;
                $destinationPath = $projectPath . '/' . $to;

                if (is_dir($sourcePath)) {
                    self::recursiveCopy($sourcePath, $destinationPath);
                } elseif (is_file($sourcePath)) {
                    self::copyFile($sourcePath, $destinationPath);
                }
            }

            $schema = $manifest['database']['schema'] ?? '';
            if ($projectPdo && $schema) {
                $schemaPath = $modulePath . '/' . ltrim((string)$schema, '/');
                if (is_file($schemaPath)) {
                    $projectPdo->exec((string)file_get_contents($schemaPath));
                }
            }

            $synced[] = (string)($manifest['label'] ?? $moduleSlug);
        }

        require_once __DIR__.'/ProjectSystemInstaller.php';
        ProjectSystemInstaller::sync($projectPath);
        return $synced;
    }

    /** Install schemas bundled with a new project, parents before addons. */
    public static function installModuleSchemas(PDO $projectPdo,string $projectPath): void
    {
        $modules=[];$states=[];
        foreach(glob($projectPath.'/modules/*/module.json')?:[] as $path){
            $manifest=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($manifest))throw new RuntimeException('Manifesto de modulo invalido.');
            $modules[basename(dirname($path))]=['path'=>dirname($path),'manifest'=>$manifest];
        }
        $install=function(string $slug)use(&$install,&$states,$modules,$projectPdo):void{
            if(($states[$slug]??0)===2)return;
            if(($states[$slug]??0)===1)throw new RuntimeException('Dependencia circular de modulos: '.$slug);
            $states[$slug]=1;$module=$modules[$slug];$manifest=$module['manifest'];
            foreach($manifest['attach_to']??[] as $parent)if(isset($modules[$parent]))$install($parent);
            $schema=$manifest['database']['schema']??'';
            if($schema!==''){
                $moduleRoot=realpath($module['path']);$schemaPath=realpath($module['path'].'/'.$schema);
                if(!$schemaPath||!str_starts_with($schemaPath,$moduleRoot.DIRECTORY_SEPARATOR)||!is_file($schemaPath))throw new RuntimeException('Schema de modulo ausente ou invalido: '.$slug);
                $sql=file_get_contents($schemaPath);if($sql===false)throw new RuntimeException('Nao foi possivel ler o schema: '.$slug);
                $projectPdo->exec($sql);
            }
            foreach($manifest['database']['tables']??[] as $table){
                $q=$projectPdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);
                if(!(int)$q->fetchColumn())throw new RuntimeException('Instalacao incompleta do modulo '.$slug.': tabela '.$table);
            }
            $states[$slug]=2;
        };
        foreach(array_keys($modules) as $slug)$install($slug);
    }

    private static function recursiveCopy(string $source, string $destination): void
    {
        if (!is_dir($source)) {
            return;
        }

        if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
            throw new RuntimeException("Nao foi possivel criar pasta: {$destination}");
        }

        foreach (scandir($source) ?: [] as $file) {
            if ($file === '.' || $file === '..' || $file === '_notes') {
                continue;
            }

            $sourcePath = $source . '/' . $file;
            $destinationPath = $destination . '/' . $file;
            if (str_ends_with(str_replace('\\', '/', $destinationPath), '/app/config/core_bridge.php')) {
                continue;
            }

            if (is_dir($sourcePath)) {
                self::recursiveCopy($sourcePath, $destinationPath);
            } elseif (is_file($sourcePath)) {
                self::copyFile($sourcePath, $destinationPath);
            }
        }
    }

    private static function copyFile(string $source, string $destination): void
    {
        $destinationDir = dirname($destination);

        if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
            throw new RuntimeException("Nao foi possivel criar pasta: {$destinationDir}");
        }

        if (is_file($destination) && md5_file($source) === md5_file($destination)) {
            return;
        }

        if (is_file($destination) && !is_writable($destination)) {
            throw new RuntimeException("Arquivo de destino sem permissao de escrita: {$destination}");
        }

        if (!@copy($source, $destination)) {
            throw new RuntimeException("Nao foi possivel copiar arquivo: {$source} para {$destination}");
        }

        @chmod($destination, 0644);
    }

    private static function projectPdo(string $projectPath): ?PDO
    {
        $configPath = $projectPath . '/app/config/database.php';

        if (!is_file($configPath)) {
            return null;
        }

        try {
            $dbConfig = ProjectDatabaseConfig::load($configPath,PROJECTS_PATH);
            return new PDO(
                'mysql:host='.$dbConfig['host'].';dbname='.$dbConfig['name'].';charset='.($dbConfig['charset']??'utf8mb4'),
                $dbConfig['user'],
                $dbConfig['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
                ]
            );
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function writeConfig(
        string $projectPath,
        array $project,
        PDO $pdo
    ): void {

        if (!is_dir($projectPath)) {
            throw new RuntimeException('Pasta do projeto inexistente.');
        }

        $file=$projectPath.'/project.json';
        if(is_link($file))throw new RuntimeException('Metadados simbólicos não permitidos.');
        $previous=is_file($file)?file_get_contents($file):false;
        $old=$previous!==false?json_decode($previous,true):[];
        $ownsTransaction=!$pdo->inTransaction();
        if($ownsTransaction)$pdo->beginTransaction();
        try {
        $lock=$pdo->prepare('SELECT id FROM projects WHERE id=? FOR UPDATE');$lock->execute([(int)$project['id']]);
        if(!$lock->fetchColumn())throw new RuntimeException('Projeto não encontrado.');
        $key=(new ProjectApiCredentials($pdo))->issue((int)$project['id'],is_string($old['core_api_key']??null)?$old['core_api_key']:'');
        $config = [
            'id'             => (int)$project['id'],
            'name'           => $project['name'],
            'slug'           => $project['slug'],
            'owner_name'     => $project['owner_name'] ?? null,
            'owner_email'    => $project['owner_email'] ?? null,
            'status'         => $project['status'],
            'billing_status' => $project['billing_status'],
            'expires_at'     => $project['expires_at'],
            'plan_id'        => isset($project['plan_id']) ? (int)$project['plan_id'] : null,
            'plan_price_id'  => isset($project['plan_price_id']) ? (int)$project['plan_price_id'] : null,
            'plan_name'      => $project['plan_name'] ?? null,
            'billing_cycle'  => $project['billing_cycle'] ?? null,
            'core_api_key'   => $key,
            'version'        => 1,
            'created_at'     => $project['created_at'] ?? date('c'),
            'synced_at'      => date('c'),
        ];

        $config=array_replace(is_array($old)?$old:[],$config);
        $text=json_encode($config,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        ProjectPrivateFile::replace($file,$text);
        if($ownsTransaction)$pdo->commit();
        }catch(Throwable $e){
            if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }
}
