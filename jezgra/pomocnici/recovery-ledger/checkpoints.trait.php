<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyRecoveryCheckpoints
{
    /** Optional operator-managed checkpoint, stored independently of the content root.
     * Pins a finalized history prefix, not the latest active state. The deployment
     * must protect the file and environment independently from the CMS account. */
    public function checkpoint(array $state, ?int $seq=null): array
    {
        $seq=$seq??count($state['history']);
        if ($seq<0 || $seq>count($state['history'])) throw new InvalidArgumentException('Invalid checkpoint sequence');
        $ring=$this->keyState(); if ($ring===false) throw new RuntimeException('Missing recovery key');
        return ['schema'=>1,'installation'=>$ring['installation'],'seq'=>$seq,
            'prefix'=>self::historyPrefix($state['history'],$seq)];
    }
    public function checkpointSummary()
    {
        $ring=$this->keyState(); if ($ring===false) return false;
        $ctx=hash_init('sha256'); hash_update($ctx,'['); $seq=0;
        $q=$this->query(null,[],null,false,false,static function(array $r) use ($ctx,&$seq): bool {
            if ($seq++) hash_update($ctx,','); hash_update($ctx,self::encode($r)); return true;
        });
        if ($q===false || $q['active']!==null || $seq!==$q['total'] || $this->keyState()!==$ring) return false;
        hash_update($ctx,']');
        return ['schema'=>1,'installation'=>$ring['installation'],'seq'=>$seq,'prefix'=>hash_final($ctx)];
    }
    public static function historyPrefix(array $history,int $seq): string
    {
        if ($seq<0 || $seq>count($history)) throw new InvalidArgumentException('Invalid checkpoint sequence');
        $ctx=hash_init('sha256'); hash_update($ctx,'[');
        for ($i=0;$i<$seq;$i++) { if ($i) hash_update($ctx,','); hash_update($ctx,self::encode($history[$i])); }
        hash_update($ctx,']'); return hash_final($ctx);
    }

    // Detached Ed25519 signature; the secret signing key is never needed by CMS.
    public static function verifyAnchor(string $raw,string $publicKey)
    {
        if (!function_exists('sodium_crypto_sign_verify_detached') || !preg_match('/^[a-f0-9]{64}$/D',$publicKey)) return false;
        try {
            $env=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($env) || !is_array($env['checkpoint']??null) || !is_string($env['signature']??null) || !preg_match('/^[a-f0-9]{128}$/D',$env['signature'])) return false;
            $cp=$env['checkpoint'];
            if (array_keys($cp)!==['schema','installation','seq','prefix'] || $cp['schema']!==1 || !is_int($cp['seq']) || $cp['seq']<0 ||
                !is_string($cp['installation']) || !preg_match('/^[a-f0-9]{64}$/D',$cp['installation']) || !is_string($cp['prefix']) || !preg_match('/^[a-f0-9]{64}$/D',$cp['prefix'])) return false;
            return sodium_crypto_sign_verify_detached(hex2bin($env['signature']),"brendy-anchor-v1\0".self::encode($cp),hex2bin($publicKey))?$cp:false;
        } catch (Throwable $e) { return false; }
    }

    // Run only by the independent operator, under its own exclusive lock.
    // Full history is the consistency proof; do not sign a fork of an old prefix.
    public static function signAnchor(array $proposal,?string $previous,string $secret)
    {
        if (!function_exists('sodium_crypto_sign_detached') || !preg_match('/^[a-f0-9]{128}$/D',$secret)) return false;
        try {
            $history=$proposal['history']??null; $install=$proposal['installation']??null;
            if (!is_array($history) || !array_is_list($history) || count($history)>self::MAX_HISTORY || !is_string($install) || !preg_match('/^[a-f0-9]{64}$/D',$install)) return false;
            foreach ($history as $i=>$r) if (!is_array($r) || ($r['seq']??null)!==$i+1) return false;
            $key=hex2bin($secret); $public=bin2hex(sodium_crypto_sign_publickey_from_secretkey($key));
            if ($previous!==null) {
                $old=self::verifyAnchor($previous,$public);
                if ($old===false || $old['installation']!==$install || $old['seq']>count($history) || !hash_equals($old['prefix'],self::historyPrefix($history,$old['seq']))) return false;
            }
            $cp=['schema'=>1,'installation'=>$install,'seq'=>count($history),'prefix'=>self::historyPrefix($history,count($history))];
            
            $signed=self::encode(['checkpoint'=>$cp,'signature'=>bin2hex(sodium_crypto_sign_detached("brendy-anchor-v1\0".self::encode($cp),$key))]);
            return self::verifyAnchor($signed,$public)===$cp ? $signed : false;
        } catch (Throwable $e) { return false; }
    }

    // null means no configured anchor; false means configured but invalid.
    private function loadCheckpoint()
    {
        $file=getenv('BRENDY_RECOVERY_CHECKPOINT'); $pub=getenv('BRENDY_RECOVERY_ANCHOR_PUBLIC_KEY');
        if ($file===false || $file==='') return $pub===false || $pub==='' ? null : false;
        $root=dirname($this->tmp); $real=realpath($file);
        if ($real===false || $real!==$file || $real===$root || str_starts_with($real,$root.DS) || is_link($file)) return false;
        $raw=Filesystem::readFileBounded($file,4096,1); if (!is_string($raw)) return false;
        try {
            $anchor=($pub!==false && $pub!=='')?self::verifyAnchor($raw,$pub):json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($anchor) || array_keys($anchor)!==['schema','installation','seq','prefix'] || $anchor['schema']!==1 ||
                !is_string($anchor['installation']) || !preg_match('/^[a-f0-9]{64}$/D',$anchor['installation']) || !is_int($anchor['seq']) || $anchor['seq']<0 ||
                !is_string($anchor['prefix']) || !preg_match('/^[a-f0-9]{64}$/D',$anchor['prefix'])) return false;
            return $anchor;
        } catch (Throwable $e) { return false; }
    }
    private function checkpointMatches(array $state): bool
    {
        $anchor=$this->loadCheckpoint(); if ($anchor===null) return true; if ($anchor===false) return false;
        try { return $anchor===$this->checkpoint($state,$anchor['seq']); } catch (Throwable $e) { return false; }
    }

}
