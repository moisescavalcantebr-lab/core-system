<?php
declare(strict_types=1);

/** Presentation only: dependencies remain enforced by the installer. */
function baseModuleCatalog(array $catalog, bool $available, array $filters): array
{
    $all=[];foreach($catalog as$module)$all[$module['slug']]=$module;
    $retired=static fn(array $m):bool=>in_array($m['status'],['legacy','deprecated'],true);
    $parents=[];
    foreach($all as$slug=>$module){
        if($module['kind']!=='addon')continue;
        foreach($module['attach_to']as$parent){
            if($parent!==$slug&&isset($all[$parent])&&$retired($module)===$retired($all[$parent])){$parents[$slug]=$parent;break;}
        }
    }
    // Malformed cyclic relationships must not hide entries or recurse forever.
    foreach(array_keys($parents)as$slug){$seen=[];$cursor=$slug;while(isset($parents[$cursor])){if(isset($seen[$cursor])){unset($parents[$slug]);break;}$seen[$cursor]=true;$cursor=$parents[$cursor];}}
    $selected=[];$matches=[];
    foreach($all as$slug=>$module){
        if(!$available&&!$module['installed'])continue;
        $haystack=mb_strtolower($module['label'].' '.$slug.' '.$module['description'].' '.implode(' ',$module['tags']).' '.implode(' ',$module['attach_to']),'UTF-8');
        if(($filters['search']??'')!==''&&!str_contains($haystack,mb_strtolower($filters['search'],'UTF-8')))continue;
        if(($filters['category']??'')!==''&&$module['category']!==$filters['category'])continue;
        if(($filters['segment']??'')!==''&&!in_array($filters['segment'],$module['segments'],true))continue;
        if(($filters['state']??'')==='installed'&&!$module['installed'])continue;
        if(($filters['state']??'')==='available'&&$module['installed'])continue;
        $selected[$slug]=true;$matches[$slug]=true;
    }
    foreach(array_keys($selected)as$slug){$cursor=$slug;while(isset($parents[$cursor])){$cursor=$parents[$cursor];if(!$available&&!$all[$cursor]['installed'])break;$selected[$cursor]=true;}}
    $visible=array_values(array_filter($catalog,static fn(array $m):bool=>isset($selected[$m['slug']])));
    usort($visible,static fn(array $a,array $b):int=>[empty($a['installed'])?1:0,$a['display_order'],$a['label']]<=>[empty($b['installed'])?1:0,$b['display_order'],$b['label']]);
    $roots=[];$legacy=[];$children=[];$context=[];
    foreach($visible as$module){$slug=$module['slug'];if(!isset($matches[$slug]))$context[$slug]=true;
        if(isset($parents[$slug],$selected[$parents[$slug]]))$children[$parents[$slug]][]=$slug;
        elseif($retired($module))$legacy[]=$slug;
        else $roots[]=$slug;
    }
    return ['modules'=>$visible,'roots'=>$roots,'legacy'=>$legacy,'children'=>$children,'context'=>$context];
}
