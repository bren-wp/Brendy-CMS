<?php defined('BRENDY') or die('Brendy CMS.');

// Namjerno ograničena promjena roditelja statičnog podstabla.
// Ne mijenja tip, UUID ili slug; postojeći editor upravlja fizičkim premještanjem.
final class BrendyAdminContentMove
{
    const LIMIT = 100;
    const TARGET_LIMIT = 200;

    private static function digest($value)
    {
        try {
            return hash('sha256',json_encode($value,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } catch (JsonException $e) { return false; }
    }

    private static function subtree(array $db, $key)
    {
        if (!isValidPageKey($key) || !isset($db[$key]) || !is_array($db[$key])) return false;
        $rows = array();
        foreach ($db as $candidate=>$row) {
            if (!is_string($candidate) || ($candidate !== $key && !str_starts_with($candidate,$key.'/'))) continue;
            if (!isValidPageKey($candidate) || !is_array($row) || ($row['type'] ?? null) !== 'static' ||
                !isValidPageUuid($row['uuid'] ?? null) || count($rows) >= self::LIMIT) return false;
            $rows[$candidate] = $row;
        }
        foreach ($rows as $candidate=>$row) {
            if ($candidate !== $key && !isset($rows[BrendyAdminContentOrder::parentOf($candidate)])) return false;
        }
        ksort($rows,SORT_STRING);
        return $rows;
    }

    public static function sourceToken(array $db, $key)
    {
        $rows = self::subtree($db,$key);
        if ($rows === false || $rows === array()) return false;
        $digest = self::digest($rows);
        return $digest === false ? false : $key.':'.$digest;
    }

    public static function targetToken(array $db, $key)
    {
        if ($key === '') return ':'.hash('sha256','brendy-static-root');
        if (!isValidPageKey($key) || !isset($db[$key]) || !is_array($db[$key]) ||
            ($db[$key]['type'] ?? null) !== 'static' || !isValidPageUuid($db[$key]['uuid'] ?? null)) return false;
        // Provjeri cijeli lanac roditelja; ne premještaj javni sadržaj pod privatnu granu.
        $parent = $key;
        $chain = array();
        while ($parent !== '') {
            if (!isset($db[$parent]) || !is_array($db[$parent]) ||
                !in_array($db[$parent]['type'] ?? null,array('static','published','sticky'),true)) return false;
            $chain[$parent] = $db[$parent];
            $parent = BrendyAdminContentOrder::parentOf($parent);
        }
        $digest = self::digest($chain);
        return $digest === false ? false : $key.':'.$digest;
    }

    public static function choices(array $db, array $rows)
    {
        $sources = array();
        foreach ($rows as $row) {
            $token = self::sourceToken($db,$row['key']);
            if ($token !== false) $sources[] = array('key'=>$row['key'],'title'=>$row['title'],'token'=>$token);
        }
        $targets = array(array('key'=>'','title'=>'','token'=>self::targetToken($db,'')));
        foreach ($db as $key=>$row) {
            if (!is_string($key) || !is_array($row) || ($row['type'] ?? null) !== 'static') continue;
            if (count($targets) >= self::TARGET_LIMIT) break;
            $token = self::targetToken($db,$key);
            if ($token !== false) $targets[] = array('key'=>$key,'title'=>is_string($row['title'] ?? null) ? $row['title'] : '','token'=>$token);
        }
        return array('sources'=>$sources,'targets'=>$targets);
    }

    public static function plan(array $db, $sourceToken, $targetToken, $role)
    {
        if (!in_array($role,array('admin','editor'),true) ||
            !is_string($sourceToken) || !is_string($targetToken) ||
            strlen($sourceToken)>265 || strlen($targetToken)>265 ||
            substr_count($sourceToken,':')!==1 || substr_count($targetToken,':')!==1) return false;
        list($key,$sourceHash)=explode(':',$sourceToken,2);
        list($parent,$targetHash)=explode(':',$targetToken,2);
        if (!isValidPageKey($key) || ($parent!=='' && !isValidPageKey($parent)) ||
            $parent===$key || str_starts_with($parent,$key.'/') ||
            $parent===BrendyAdminContentOrder::parentOf($key)) return false;
        $expectedSource=self::sourceToken($db,$key);
        $expectedTarget=self::targetToken($db,$parent);
        if ($expectedSource===false || $expectedTarget===false ||
            !hash_equals($expectedSource,$sourceToken) || !hash_equals($expectedTarget,$targetToken)) return false;
        $slug=substr($key,strrpos('/'.$key,'/'));
        $newKey=$parent==='' ? $slug : $parent.'/'.$slug;
        if (!isValidPageKey($newKey)) return false;
        $rows=self::subtree($db,$key);
        if ($rows===false) return false;
        foreach ($rows as $old=>$row) {
            $target=$newKey.substr($old,strlen($key));
            if (!isValidPageKey($target) || array_key_exists($target,$db)) return false;
        }
        return array('key'=>$key,'parent'=>$parent,'slug'=>$slug,'newKey'=>$newKey,
            'contentVersion'=>pageVersionFingerprint($key,$db[$key]));
    }

    public static function execute($sourceToken,$targetToken,$actor)
    {
        global $pages,$users;
        if (!is_string($actor) || $actor==='' || contentMutationLockDepth()!==0 ||
            !acquireContentMutationLock()) return false;
        try {
            if (!refreshContentMutationState()) return false;
            $account=$users->getUserDB($actor);
            $plan=self::plan($pages->db,$sourceToken,$targetToken,is_array($account) ? ($account['role'] ?? null) : null);
            if ($plan===false || $pages->generateKey($plan['slug'],$plan['parent'],false,$plan['key'])!==$plan['newKey']) return false;
            $args=array('key'=>$plan['key'],'parent'=>$plan['parent'],'slug'=>$plan['slug'],
                'contentVersion'=>$plan['contentVersion'],'type'=>'static');
            return editPageUnlocked($args,$actor);
        } finally { releaseContentMutationLock(); }
    }
}
