<?php defined('BRENDY') or die('Brendy CMS.');

// Fiksni primatelj iz postavki sustava. Bez korisničkih mail zaglavlja,
// privitaka, vanjskog dohvaćanja ili pohrane sadržaja poruke na disk.
final class BrendyContactForm
{
    const TTL = 1800;

    public static function issue($key,$ip,$secret,$now)
    {
        if (!isValidPageKey($key)||!filter_var($ip,FILTER_VALIDATE_IP)||
            !is_string($secret)||preg_match('/^[a-f0-9]{64}$/D',$secret)!==1||!is_int($now)) return false;
        $nonce=bin2hex(random_bytes(16));
        $payload=$now.'.'.$nonce;
        return $payload.'.'.hash_hmac('sha256',"Brendy-Contact-v1\n".$key."\n".$ip."\n".$payload,hex2bin($secret));
    }

    public static function verify($token,$key,$ip,$secret,$now)
    {
        if (!is_string($token)||preg_match('/^([0-9]{10})\.([a-f0-9]{32})\.([a-f0-9]{64})$/D',$token,$m)!==1||
            !isValidPageKey($key)||!filter_var($ip,FILTER_VALIDATE_IP)||!is_string($secret)||preg_match('/^[a-f0-9]{64}$/D',$secret)!==1||
            !is_int($now)||$now-(int)$m[1]<2||$now-(int)$m[1]>self::TTL) return false;
        return hash_equals(hash_hmac('sha256',"Brendy-Contact-v1\n".$key."\n".$ip."\n".$m[1].'.'.$m[2],hex2bin($secret)),$m[3]);
    }

    public static function validate(array $input)
    {
        foreach(array('contact_name','contact_email','contact_message','contact_website') as $field)
            if(!is_string($input[$field]??null))return false;
        $name=trim($input['contact_name']);$email=trim($input['contact_email']);$message=trim($input['contact_message']);
        if($input['contact_website']!==''||$name===''||strlen($name)>200||strlen($email)>254||
            !filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($message)<5||strlen($message)>8000||
            preg_match('/[\x00-\x1F\x7F]/',$name.$email)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$message)||
            !mb_check_encoding($name.$email.$message,'UTF-8'))return false;
        return array('name'=>$name,'email'=>$email,'message'=>$message);
    }

    // Jedan zaključani, ograničeni dnevnik. Nema IP adresa ili teksta poruka.
    // Rezervacija se sprema prije transporta: ponovni zahtjev ne šalje duplikat.
    public static function reserve($directory,$token,$ip,$secret,$now)
    {
        if(!is_string($directory)||!is_dir($directory)||is_link($directory))return false;
        $file=rtrim($directory,DS).DS.'contact-rate.json';
        $lock=Filesystem::acquireLock($file.'.lock',LOCK_EX|LOCK_NB,0600);
        if($lock===false)return false;
        try{
            $rows=array();
            if(file_exists($file)||is_link($file)){
                $raw=Filesystem::readFileBounded($file,524288,0);
                if(!is_string($raw))return false;
                $rows=json_decode($raw,true);
                if(!is_array($rows)||!array_is_list($rows)||count($rows)>1000)return false;
            }
            $ipHash=hash_hmac('sha256',"Brendy-Contact-IP-v1\n".$ip,hex2bin($secret));
            $tokenHash=hash('sha256',$token);$active=array();$count=0;
            foreach($rows as $row){
                if(!is_array($row)||!is_int($row['time']??null)||!is_string($row['ip']??null)||!is_string($row['token']??null))return false;
                if($row['time']>$now||$row['time']<0)return false;
                if($now-$row['time']>self::TTL)continue;
                if(hash_equals($row['token'],$tokenHash))return false;
                if($now-$row['time']<600&&hash_equals($row['ip'],$ipHash))$count++;
                $active[]=$row;
            }
            if($count>=3||count($active)>=100)return false;
            $active[]=array('time'=>$now,'ip'=>$ipHash,'token'=>$tokenHash);
            $encoded=json_encode($active);
            return is_string($encoded)&&Filesystem::atomicWrite($file,$encoded,0600);
        }finally{Filesystem::releaseLock($lock);}
    }

    public static function enabled($page,$pages,$recipient)
    {
        if(!is_object($page)||!is_object($pages)||!is_string($recipient)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||
            !$pages->isPubliclyAccessible($page->key()))return false;
        $html=brendySanitizeContentHtml($page->contentRaw());
        if(strpos($html,'brendy-dynamic-contact-form')===false||!class_exists('DOMDocument'))return false;
        $dom=new DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try{$loaded=$dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_COMPACT);}
        finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        if(!$loaded)return false;
        $xpath=new DOMXPath($dom);
        $nodes=$xpath->query('//body//section[contains(concat(" ",normalize-space(@class)," ")," brendy-dynamic-block ") and contains(concat(" ",normalize-space(@class)," ")," brendy-dynamic-contact-form ")]');
        return $nodes!==false&&$nodes->length>0&&$nodes->length<=20;
    }

    public static function handle($page,$pages,$site,$security,$L)
    {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!array_key_exists('brendy_contact',$_POST))return;
        header('Cache-Control: no-store, private, max-age=0');
        $recipient=$site->contactEmail();$sender=$site->emailFrom();
        if(!empty($GLOBALS['BRENDY_PREVIEW_MODE'])||!self::enabled($page,$pages,$recipient)||!is_string($sender)||!filter_var($sender,FILTER_VALIDATE_EMAIL)||!$security->sameOriginRequest()){
            http_response_code(403);exit($L->g('Forbidden'));
        }
        $token=$_POST['brendy_contact'];$secret=$security->identityHmacKey();$ip=$security->getUserIp();$now=time();
        $data=self::validate($_POST);
        if($data===false||!self::verify($token,$page->key(),$ip,$secret,$now)){
            http_response_code(400);exit($L->g('Invalid contact request'));
        }
        if(!self::reserve(PATH_TMP,$token,$ip,$secret,$now)){
            http_response_code(429);header('Retry-After: 600');exit($L->g('Please try again later'));
        }
        $escape=static fn($value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,CHARSET);
        $body='<p>'.$escape($data['name']).'</p><p>'.$escape($data['email']).'</p><p>'.nl2br($escape($data['message'])).'</p>';
        try{$ok=Email::send(array('fromName'=>BRENDY_NAME,'from'=>$sender,'to'=>$recipient,'subject'=>'Website contact','message'=>$body));}
        catch(Throwable $e){$ok=false;}
        if(!$ok){http_response_code(503);exit($L->g('Message delivery unavailable'));}
        header('Location: '.$page->permalink().'?contact=sent',true,303);exit;
    }
}
