<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyRecoveryLookup
{
    // Derived acceleration data, never an authority for recovery or global
    // integrity. A stale/missing/corrupt cache falls back to a full query.
    // Callers hold the restore gate; rebuild requires exclusive access.
    private static function lookupBucket(string $id): string { return substr(hash('sha256',$id),0,2); }
    private function bucketName(string $bucket): string { return 'restore-ledger-lookup-bucket-'.$bucket.'.json'; }
    // Child files are isolated from recovery maintenance scans. Each directory
    // is a single hash prefix and has at most sixteen direct child directories.
    // Existing flat cache nodes are read only as a migration fallback.
    private function lookupNodeName(string $prefix,bool $create=false)
    {
        if (!preg_match('/^[a-f0-9]{2,8}$/D',$prefix)) return false;
        if (strlen($prefix)===2) return $this->bucketName($prefix);
        $root=RestoreJournal::identity($this->tmp);
        if (!is_array($root) || $root[2]!==0040000 || realpath($this->tmp)!==$this->tmp) return false;
        $relative=self::LOOKUP_DIRECTORY;
        $parts=[self::LOOKUP_DIRECTORY,substr($prefix,0,2)];
        for ($i=2;$i<strlen($prefix)-1;$i++) $parts[]=$prefix[$i];
        $parent=$this->tmp; $parentId=$root; $relative='';
        foreach ($parts as $part) {
            $relative.=($relative===''?'':DS).$part;
            $path=$this->path($relative);
            $id=RestoreJournal::identity($path);
            if ($id===null && $create) {
                if (RestoreJournal::identity($parent)!==$parentId || !@mkdir($path,0700)) return false;
                $id=RestoreJournal::identity($path);
            }
            if (!is_array($id) || $id[2]!==0040000 || $id[0]!==$root[0] || realpath($path)!==$path || (@fileperms($path)&0777)!==0700 ||
                RestoreJournal::identity($parent)!==$parentId) return false;
            $parent=$path; $parentId=$id;
        }
        return $relative.DS.substr($prefix,-1).'.json';
    }
    private function lookupNodeRaw(string $prefix,string $digest)
    {
        $name=$this->lookupNodeName($prefix);
        if ($name!==false) {
            $raw=$this->privateRead($name,self::LIMIT);
            if (is_string($raw) && hash_equals($digest,hash('sha256',$raw))) return $raw;
        }
        if (strlen($prefix)===2) return false;
        $raw=$this->privateRead($this->bucketName($prefix),self::LIMIT);
        return is_string($raw) && hash_equals($digest,hash('sha256',$raw))?$raw:false;
    }
    // Derived prefix trie: bounded leaves and authenticated child digests.
    // Fixed prefix names avoid unbounded immutable cache artifacts. Interrupted
    // publication can invalidate a cache, never the authoritative ledger.
    private const LOOKUP_LEAF_LIMIT=128;
    private const LOOKUP_BUCKET_LIMIT=32768;
    private const LOOKUP_PREFIX_LIMIT=8;
    private function writeBucket(string $bucket,array $ids)
    {
        if (!preg_match('/^[a-f0-9]{2,8}$/D',$bucket) || count($ids)>self::LOOKUP_BUCKET_LIMIT) return false;
        if (count($ids)>self::LOOKUP_LEAF_LIMIT) {
            if (strlen($bucket)>=self::LOOKUP_PREFIX_LIMIT) return false;
            $groups=[];
            foreach ($ids as $id=>$seq) {
                $prefix=substr(hash('sha256',$id),0,strlen($bucket)+1);
                $groups[$prefix][$id]=$seq;
            }
            $children=[];
            foreach ($groups as $prefix=>$group) {
                $digest=$this->writeBucket((string)$prefix,$group);
                if ($digest===false) return false;
                $children[(string)$prefix]=$digest;
            }
            ksort($children,SORT_STRING);
            $value=['schema'=>2,'bucket'=>$bucket,'children'=>$children];
        } else $value=['schema'=>1,'bucket'=>$bucket,'ids'=>$ids];
        $raw=$this->seal($value,'ledger-lookup-bucket-v1');
        if (!is_string($raw) || strlen($raw)>self::LIMIT) return false;
        $name=$this->lookupNodeName($bucket,true);
        if ($name===false || ($this->privateRead($name,self::LIMIT)!==$raw && !Filesystem::atomicWrite($this->path($name),$raw,0600))) return false;
        if ($this->lookupNodeName($bucket)!==$name || $this->privateRead($name,self::LIMIT)!==$raw) return false;
        return hash('sha256',$raw);
    }
    private function writeLookupManifest(string $generation,int $count,array $buckets): bool
    {
        ksort($buckets,SORT_STRING);
        $raw=$this->seal(['schema'=>2,'generation'=>$generation,'records'=>$count,'buckets'=>$buckets],'ledger-lookup-v2');
        return is_string($raw) && Filesystem::atomicWrite($this->path(self::LOOKUP),$raw,0600);
    }
    public function rebuildLookup(): bool
    {
        if ($this->keyStatus()!=='active') return false;
        $primary=$this->privateRead(self::FILE,self::LIMIT); $keys=$this->keys();
        if (!is_string($primary) || $keys===false) return false;
        $spools=[];
        try {
            $q=$this->query(null,[],null,false,false,static function(array $r) use (&$spools): bool {
                $bucket=self::lookupBucket($r['id']);
                if (!isset($spools[$bucket])) { $f=tmpfile(); if ($f===false) return false; $spools[$bucket]=$f; }
                $line=$r['id'].' '.$r['seq']."\n";
                return fwrite($spools[$bucket],$line)===strlen($line);
            });
            if ($q===false || $this->privateRead(self::FILE,self::LIMIT)!==$primary || $this->keys()!==$keys) return false;
            $buckets=[]; $count=0;
            foreach ($spools as $bucket=>$f) {
                if (!rewind($f)) return false;
                $ids=[];
                while (($line=fgets($f,64))!==false) {
                    if (!preg_match('/^([a-f0-9]{32}) ([1-9][0-9]*)\n$/D',$line,$m) || isset($ids[$m[1]]) || count($ids)>=self::LOOKUP_BUCKET_LIMIT) return false;
                    $ids[$m[1]]=(int)$m[2];
                }
                if (!feof($f)) return false;
                $count+=count($ids);
                $digest=$this->writeBucket((string)$bucket,$ids); if ($digest===false) return false;
                $buckets[(string)$bucket]=$digest;
            }
            return $count===$q['total'] && $this->privateRead(self::FILE,self::LIMIT)===$primary && $this->keys()===$keys && $this->writeLookupManifest(hash('sha256',$primary),$count,$buckets);
        } finally { foreach ($spools as $f) fclose($f); }
    }
    private function lookupManifest(string $generation,array $keys,int $count)
    {
        $raw=$this->privateRead(self::LOOKUP,self::LIMIT);
        $map=is_string($raw)?self::openWithKeys($raw,'ledger-lookup-v2',$keys):false;
        if (!is_array($map) || ($map['schema']??null)!==2 || ($map['generation']??null)!==$generation || ($map['records']??null)!==$count || !is_array($map['buckets']??null) || count($map['buckets'])>256) return false;
        foreach ($map['buckets'] as $bucket=>$digest) if (!preg_match('/^[a-f0-9]{2}$/D',(string)$bucket) || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) return false;
        return $map['buckets'];
    }
    private function readLookupNode(string $prefix,string $digest,array $keys)
    {
        if (!preg_match('/^[a-f0-9]{2,8}$/D',$prefix)) return false;
        $raw=$this->lookupNodeRaw($prefix,$digest);
        if (!is_string($raw)) return false;
        $value=self::openWithKeys($raw,'ledger-lookup-bucket-v1',$keys);
        if (!is_array($value) || ($value['bucket']??null)!==$prefix) return false;
        if (($value['schema']??null)===1) {
            // Legacy root buckets can exceed the new leaf threshold.
            $ids=$value['ids']??null;
            if (!is_array($ids) || count($ids)>(strlen($prefix)===2?self::LOOKUP_BUCKET_LIMIT:self::LOOKUP_LEAF_LIMIT)) return false;
            foreach ($ids as $id=>$seq) if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id) || !str_starts_with(hash('sha256',$id),$prefix) || !is_int($seq) || $seq<1 || $seq>self::MAX_HISTORY) return false;
        } elseif (($value['schema']??null)===2) {
            $children=$value['children']??null;
            if (strlen($prefix)>=self::LOOKUP_PREFIX_LIMIT || !is_array($children) || !$children || count($children)>16) return false;
            foreach ($children as $child=>$hash) if (strlen((string)$child)!==strlen($prefix)+1 || !str_starts_with((string)$child,$prefix) || !preg_match('/^[a-f0-9]+$/D',(string)$child) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)) return false;
        } else return false;
        return $value;
    }
    // Mutation verifies the affected top-level bucket; reads descend only the
    // selected authenticated path. Both paths remain optional accelerators.
    private function collectLookupNode(string $prefix,string $digest,array $keys,array &$ids): bool
    {
        $node=$this->readLookupNode($prefix,$digest,$keys);
        if ($node===false) return false;
        if ($node['schema']===1) {
            foreach ($node['ids'] as $id=>$seq) {
                if (isset($ids[$id]) || count($ids)>=self::LOOKUP_BUCKET_LIMIT) return false;
                $ids[$id]=$seq;
            }
        } else foreach ($node['children'] as $child=>$hash) if (!$this->collectLookupNode((string)$child,$hash,$keys,$ids)) return false;
        return true;
    }
    private function readBucket(string $bucket,array $buckets,array $keys)
    {
        if (!isset($buckets[$bucket])) return [];
        $ids=[];
        return $this->collectLookupNode($bucket,$buckets[$bucket],$keys,$ids)?$ids:false;
    }
    private function lookupSequence(string $id,array $buckets,array $keys)
    {
        $hash=hash('sha256',$id); $prefix=substr($hash,0,2);
        $digest=$buckets[$prefix]??null;
        while ($digest!==null) {
            $node=$this->readLookupNode($prefix,$digest,$keys);
            if ($node===false) return false;
            if ($node['schema']===1) return $node['ids'][$id]??null;
            $prefix=substr($hash,0,strlen($prefix)+1);
            $digest=$node['children'][$prefix]??null;
        }
        return null;
    }
    private function updateLookup(string $old,string $new,array $keys,int $count,?array $receipt): void
    {
        $buckets=$this->lookupManifest($old,$keys,$count);
        if ($buckets===false) return;
        if ($receipt!==null) {
            $bucket=self::lookupBucket($receipt['id']); $ids=$this->readBucket($bucket,$buckets,$keys);
            if ($ids===false || isset($ids[$receipt['id']])) return;
            $ids[$receipt['id']]=$receipt['seq'];
            $digest=$this->writeBucket($bucket,$ids); if ($digest===false) return;
            $buckets[$bucket]=$digest; ++$count;
        }
        $this->writeLookupManifest($new,$count,$buckets);
    }
    public function lookup(string $id)
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) return false;
        $raw=$this->privateRead(self::FILE,self::LIMIT); $keys=$this->keys();
        // A configured external anchor always requires full prefix verification.
        if (is_string($raw) && $keys!==false && $this->keyStatus()==='active' && $this->loadCheckpoint()===null) {
            $index=$this->decodeIndex($raw,$keys);
            $buckets=$index===false?false:$this->lookupManifest(hash('sha256',$raw),$keys,$index['records']);
            $seq=$buckets===false?false:$this->lookupSequence($id,$buckets,$keys);
            if ($index!==false && $seq!==false) {
                if (is_int($seq) && $seq>=1 && $seq<=$index['records']) {
                    $i=intdiv($seq-1,self::SHARD_SIZE); $offset=($seq-1)%self::SHARD_SIZE;
                    if (!$index['shards']) { $entries=$index['tail']; $offset=$seq-1; }
                    else $entries=$i===count($index['shards'])?$index['tail']:$this->segmentEntries($index['shards'][$i],$i,$keys);
                    $r=is_array($entries)?($entries[$offset]??null):null;
                    if (self::validReceipt($r,$seq) && $r['id']===$id && $this->privateRead(self::FILE,self::LIMIT)===$raw && $this->keys()===$keys && $this->loadCheckpoint()===null) return $r;
                }
            }
        }
        // Negative lookup also checks all segments, so an incomplete cache
        // cannot turn an existing transaction into a false negative.
        $q=$this->query(null,[$id]); return $q===false?false:($q['matches'][$id]??null);
    }

}
