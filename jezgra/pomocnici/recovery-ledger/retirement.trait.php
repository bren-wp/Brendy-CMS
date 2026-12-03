<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyRecoveryRetirement
{
    // Scan names first, then validate plans one at a time against the signed
    // receipt and cursor. Do not hold all media manifests in memory.
    private function gcEvidence()
    {
        $files=[]; $count=0;
        try {
            foreach (new FilesystemIterator($this->tmp,FilesystemIterator::SKIP_DOTS) as $entry) {
                if (++$count>self::MAINTENANCE_SCAN_LIMIT) return false;
                $name=$entry->getFilename();
                if (preg_match('/^restore-gc-([a-f0-9]{32})(-cursor)?\.json$/D',$name,$m)) $files[$name]=isset($m[2])?'gc-cursor-v1':'gc-plan-v1';
            }
        } catch (Throwable $e) { return false; }
        $planIds=[];
        foreach ($files as $name=>$domain) if ($domain==='gc-plan-v1') $planIds[]=substr($name,11,32);
        $receipts=[]; $offset=0;
        foreach ($files as $name=>$domain) {
            if ($domain==='gc-cursor-v1') {
                if (!isset($files[str_replace('-cursor.json','.json',$name)])) return false;
                continue;
            }
            $id=substr($name,11,32);
            if ($offset%100===0) {
                $q=$this->query(null,array_slice($planIds,$offset,100));
                if ($q===false) return false;
                $receipts=$q['matches']; unset($q);
            }
            ++$offset; $receipt=$receipts[$id]??null;
            if (($receipt['result']??null)!=='committed') return false;
            $raw=$this->privateRead($name,self::LIMIT); $plan=is_string($raw)?$this->open($raw,$domain):false;
            if (!is_array($receipt) || !is_array($plan) || ($plan['schema']??null)!==1 ||
                ($plan['name']??null)!=='backup-restore-rollback-'.$id || ($plan['root']??null)!==RestoreJournal::identity($this->tmp) ||
                !is_array($plan['entries']??null) || !array_is_list($plan['entries']) || !$plan['entries'] || count($plan['entries'])>10000) return false;
            $last=$plan['entries'][count($plan['entries'])-1];
            if (($last['path']??null)!=='' || ($last['id']??null)!==$receipt['garbage']['id'] || ($last['digest']??null)!==$receipt['garbage']['digest']) return false;
            $cursorName=substr($name,0,-5).'-cursor.json';
            if (isset($files[$cursorName])) {
                $raw=$this->privateRead($cursorName,self::LIMIT); $cursor=is_string($raw)?$this->open($raw,'gc-cursor-v1'):false;
                if (!is_array($cursor) || ($cursor['plan']??null)!==self::digest($plan) || !is_int($cursor['next']??null) || $cursor['next']<0 || $cursor['next']>count($plan['entries'])) return false;
            }
        }
        return $files;
    }

    // Certificates attest to the exact bytes of previously authenticated
    // shards, never to arbitrary paths. Keep them after deletion for audit.
    private function retirement()
    {
        if (RestoreJournal::identity($this->path(self::RETIREMENT))===null) return ['schema'=>1,'digests'=>[],'pages'=>[]];
        $raw=$this->privateRead(self::RETIREMENT,self::LIMIT);
        $value=is_string($raw)?$this->open($raw,'shard-retirement-v1'):false;
        if (!is_array($value) || ($value['schema']??null)!==1 || !is_array($value['digests']??null) || count($value['digests'])>self::RETIREMENT_CERT_LIMIT) return false;
        if (!array_key_exists('pages',$value)) $value['pages']=[];
        if (!is_array($value['pages']) || count($value['pages'])>self::RETIREMENT_CERT_LIMIT) return false;
        foreach (['digests','pages'] as $type) foreach ($value[$type] as $digest=>$time) if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest) || !is_int($time) || $time<=0) return false;
        return $value;
    }
    private function recordRetirement(): bool
    {
        $ring=$this->keyState(); $proof=$this->retirement();
        if ($ring===false || $ring['previous']===null || $proof===false) return false;
        $old=hex2bin($ring['previous']); $count=0;
        try {
            foreach (new FilesystemIterator($this->tmp,FilesystemIterator::SKIP_DOTS) as $entry) {
                if (++$count>self::MAINTENANCE_SCAN_LIMIT) return false;
                $name=$entry->getFilename();
                if (!preg_match('/^restore-ledger-(shard|page)-(?:copy-)?([a-f0-9]{64})\.json$/D',$name,$m)) continue;
                $page=$m[1]==='page'; $type=$page?'pages':'digests'; $digest=$m[2];
                if (isset($proof[$type][$digest])) continue;
                $raw=$this->privateRead($name,$page?16384:self::SHARD_LIMIT);
                if (!is_string($raw) || !hash_equals($digest,hash('sha256',$raw))) continue;
                if ($page) {
                    if (!self::validRetiredPage(self::openWithKey($raw,'ledger-page-v3',$old))) continue;
                    if (count($proof['pages'])>=self::RETIREMENT_CERT_LIMIT) return false;
                    $proof['pages'][$digest]=time();
                    continue;
                }
                $shard=self::openWithKey($raw,'ledger-shard-v2',$old);
                if (!is_array($shard) || ($shard['schema']??null)!==1 || !is_int($shard['start']??null) || $shard['start']<1 ||
                    !is_array($shard['entries']??null) || !array_is_list($shard['entries']) || count($shard['entries'])!==self::SHARD_SIZE) continue;
                foreach ($shard['entries'] as $i=>$r) if (!self::validReceipt($r,$shard['start']+$i)) continue 2;
                if (count($proof['digests'])>=self::RETIREMENT_CERT_LIMIT) return false;
                $proof['digests'][$digest]=time();
            }
        } catch (Throwable $e) { return false; }
        $sealed=$this->seal($proof,'shard-retirement-v1');
        return is_string($sealed) && strlen($sealed)<=self::LIMIT && Filesystem::atomicWrite($this->path(self::RETIREMENT),$sealed,0600);
    }
    private static function validRetiredPage($value): bool
    {
        if (!is_array($value) || array_keys($value)!==['schema','start','shards'] || $value['schema']!==1 ||
            !is_int($value['start']) || $value['start']<0 || $value['start']%self::INDEX_PAGE_SIZE!==0 ||
            $value['start']>=intdiv(self::MAX_HISTORY,self::SHARD_SIZE) ||
            !is_array($value['shards']) || !array_is_list($value['shards']) || !$value['shards'] ||
            count($value['shards'])>self::INDEX_PAGE_SIZE ||
            $value['start']+count($value['shards'])>intdiv(self::MAX_HISTORY,self::SHARD_SIZE)) return false;
        foreach ($value['shards'] as $d) if (!is_string($d) || !preg_match('/^[a-f0-9]{64}$/D',$d)) return false;
        return true;
    }
    public function retirementCount()
    {
        $proof=$this->retirement(); return $proof===false?false:count($proof['digests']);
    }
    public function pageRetirementCount()
    {
        $proof=$this->retirement(); return $proof===false?false:count($proof['pages']);
    }

    // Caller holds exclusive recovery gate; only exact unreferenced, aged,
    // authenticated shards or exact retirement-certified bytes are candidates.
    // Never touch unproven files, a divergent mirror, or active recovery state.
    public function orphanShards(bool $remove=false)
    {
        return $this->orphanObjects(false,$remove);
    }
    public function orphanPages(bool $remove=false)
    {
        return $this->orphanObjects(true,$remove);
    }
    private function orphanObjects(bool $page,bool $remove)
    {
        $state=$this->query();
        if ($state===false || $state['active']!==null || $this->keyStatus()!=='active' ||
            (new RestoreJournal(dirname($this->tmp)))->pending() || $this->mirrorStatus()!=='in-sync') return false;
        $root=RestoreJournal::identity($this->tmp);
        if (!is_array($root) || $root[2]!==0040000 || realpath($this->tmp)!==$this->tmp) return false;
        $refs=[]; $indexes=[];
        foreach ([self::FILE,self::MIRROR] as $name) {
            $raw=$this->privateRead($name,self::LIMIT); if (!is_string($raw)) return false;
            $indexes[$name]=hash('sha256',$raw);
            $keys=$this->keys(); $index=$keys===false?false:$this->decodeIndex($raw,$keys);
            if ($index===false) return false;
            if ($page) {
                $v3=self::openWithKeys($raw,'ledger-index-v3',$keys);
                if ($v3!==false) foreach ($v3['pages'] as $digest) $refs[$digest]=true;
            } else foreach ($index['shards'] as $digest) $refs[$digest]=true;
        }
        $proof=$this->retirement(); if ($proof===false) return false;
        $kind=$page?'page':'shard'; $type=$page?'pages':'digests'; $limit=$page?16384:self::SHARD_LIMIT;
        $candidates=[]; $count=0;
        try {
            foreach (new FilesystemIterator($this->tmp,FilesystemIterator::SKIP_DOTS) as $entry) {
                if (++$count>self::MAINTENANCE_SCAN_LIMIT) return false;
                $name=$entry->getFilename();
                if (!preg_match('/^restore-ledger-'.$kind.'-(?:copy-)?([a-f0-9]{64})\.json$/D',$name,$m) || isset($refs[$m[1]])) continue;
                $path=$this->path($name); $id=RestoreJournal::identity($path); $mtime=@filemtime($path);
                if (!is_array($id) || $id[2]!==0100000 || !is_int($mtime) || $mtime>time()-86400) continue;
                $raw=$this->privateRead($name,$limit);
                if (!is_string($raw) || hash('sha256',$raw)!==$m[1]) continue;
                $value=$this->open($raw,$page?'ledger-page-v3':'ledger-shard-v2');
                if (($page?!self::validRetiredPage($value):$value===false) && !isset($proof[$type][$m[1]])) continue;
                if (count($candidates)<self::SWEEP_BATCH_LIMIT) $candidates[$name]=[$id,$m[1],strlen($raw),$mtime];
            }
        } catch (Throwable $e) { return false; }
        if (!$remove) return array_keys($candidates);
        $removed=[];
        foreach ($candidates as $name=>[$id,$hash,$size,$mtime]) {
            if (RestoreJournal::identity($this->tmp)!==$root || $this->retirement()!==$proof) return false;
            foreach ($indexes as $indexName=>$expected) {
                $raw=$this->privateRead($indexName,self::LIMIT);
                if (!is_string($raw) || hash('sha256',$raw)!==$expected) return false;
            }
            $path=$this->path($name); $raw=$this->privateRead($name,$limit);
            if (!is_string($raw) || strlen($raw)!==$size || hash('sha256',$raw)!==$hash || RestoreJournal::identity($path)!==$id || @filemtime($path)!==$mtime || !@unlink($path)) return false;
            $removed[]=$name;
        }
        return $removed;
    }

}
