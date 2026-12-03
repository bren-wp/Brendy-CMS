<?php defined('BRENDY') or die('Brendy CMS.');

// Dinamički blokovi obrađuju se tek nakon sanitizacije i samo na javnoj
// pojedinačnoj stranici. Sve poveznice i kontrole izrađuje vlastiti CMS.
final class BrendyDynamicContentBlocks
{
    const TYPES = array('posts','categories','related-content','breadcrumb','search','contact-form');
    const LIMIT = 12;

    private static function element(DOMDocument $dom, $tag, $text = null)
    {
        $element = $dom->createElement($tag);
        if (is_string($text)) $element->appendChild($dom->createTextNode($text));
        return $element;
    }

    private static function title($row, $fallback)
    {
        $title = is_array($row) && is_string($row['title'] ?? null) ? $row['title'] : '';
        return $title === '' ? $fallback : html_entity_decode($title,ENT_QUOTES|ENT_HTML5,CHARSET);
    }

    private static function pageLink($dom,$pages,$key,$base)
    {
        if (!is_string($key) || !isValidPageKey($key) || !$pages->isPubliclyAccessible($key)) return false;
        $path = brendyPageKeyUrlPath($key);
        if (!is_string($path)) return false;
        $link = self::element($dom,'a',self::title($pages->getPageDB($key),$key));
        $link->setAttribute('href',$base.$path);
        return $link;
    }

    private static function addList($dom,$section,$links,$ordered=false)
    {
        if (!$links) return false;
        $list=self::element($dom,$ordered?'ol':'ul');
        foreach($links as $link){$item=self::element($dom,'li');$item->appendChild($link);$list->appendChild($item);}
        $section->appendChild($list);return true;
    }

    // $context dolazi isključivo iz produkcijskih objekata ili izoliranog testa,
    // nikada iz korisničkog JSON-a ili atributa umetnutih u HTML.
    public static function expand($html,$key,$pages,array $context)
    {
        if (!is_string($html) || strpos($html,'brendy-dynamic-block')===false || !class_exists('DOMDocument') ||
            !is_object($pages) || !isValidPageKey($key) || !$pages->isPubliclyAccessible($key)) return $html;
        foreach(array('pagesBase','categoriesBase','home') as $field){
            if (!is_string($context[$field]??null) || brendySanitizeContentUrl($context[$field],false)===false) return $html;
        }
        $dom=new DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try {$loaded=$dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_COMPACT);}
        finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
        if (!$loaded) return $html;
        $body=$dom->getElementsByTagName('body')->item(0);
        if (!$body) return $html;
        $xpath=new DOMXPath($dom);
        $nodes=$xpath->query('.//section[contains(concat(" ",normalize-space(@class)," ")," brendy-dynamic-block ")]',$body);
        if (!$nodes || $nodes->length>20) return $html;
        $cached=array();
        foreach(iterator_to_array($nodes) as $section){
            if (!$section->parentNode)continue;
            $classes=preg_split('/\s+/',trim($section->getAttribute('class')));
            $types=array_values(array_filter(self::TYPES,static fn($type)=>in_array('brendy-dynamic-'.$type,$classes,true)));
            if(count($types)!==1)continue;
            $type=$types[0];
            // Blok sadrži samo korisnički naslov. Ostatak se uvijek obnavlja.
            $heading=null;
            foreach(iterator_to_array($section->childNodes) as $child){
                if($heading===null && $child instanceof DOMElement && strtolower($child->tagName)==='h3')$heading=$child->textContent;
                $section->removeChild($child);
            }
            if(is_string($heading)&&$heading!=='')$section->appendChild(self::element($dom,'h3',$heading));
            $links=array();$hasContent=false;
            if($type==='posts'||$type==='related-content'){
                if(!array_key_exists($type,$cached)){
                    if($type==='posts')$cached[$type]=$pages->getPublicList(1,self::LIMIT,true,false,true);
                    else $cached[$type]=is_callable($context['related']??null)?($context['related'])():array();
                }
                foreach(is_array($cached[$type])?array_slice($cached[$type],0,self::LIMIT):array() as $candidate){
                    if($candidate===$key)continue;
                    $link=self::pageLink($dom,$pages,$candidate,$context['pagesBase']);if($link)$links[]=$link;
                }
                $hasContent=self::addList($dom,$section,$links);
            } elseif($type==='breadcrumb'){
                $home=self::element($dom,'a',(string)($context['homeLabel']??'Home'));$home->setAttribute('href',$context['home']);$links[]=$home;
                $prefix='';
                foreach(explode('/',$key) as $part){
                    $prefix=$prefix===''?$part:$prefix.'/'.$part;
                    if($prefix===$key){$current=self::element($dom,'span',self::title($pages->getPageDB($key),$key));$current->setAttribute('aria-current','page');$links[]=$current;break;}
                    $link=self::pageLink($dom,$pages,$prefix,$context['pagesBase']);if($link)$links[]=$link;
                }
                $section->setAttribute('role','navigation');$section->setAttribute('aria-label',(string)($context['breadcrumbLabel']??'Breadcrumb'));
                $hasContent=self::addList($dom,$section,$links,true);
            } elseif($type==='categories'){
                // Kategorije s isključivo privatnim sadržajem ne smiju procuriti.
                if(!isset($cached['categories'])){
                    $cached['categories']=array();
                    foreach($pages->getPublicList(1,-1,true,true,true)?:array() as $candidate){
                        $row=$pages->getPageDB($candidate);
                        $category=is_array($row)?($row['category']??null):null;
                        if(is_string($category)&&$category!=='')$cached['categories'][$category]=true;
                    }
                }
                $rows=is_array($context['categories']??null)?$context['categories']:array();
                foreach($rows as $category=>$row){
                    if(count($links)>=self::LIMIT)break;
                    if(!is_string($category)||!isset($cached['categories'][$category])||!isValidPageKey($category)||str_contains($category,'/')||
                        !is_array($row)||!is_string($row['name']??null))continue;
                    $path=brendyPageKeyUrlPath($category);if($path===false)continue;
                    $link=self::element($dom,'a',html_entity_decode($row['name'],ENT_QUOTES|ENT_HTML5,CHARSET));
                    $link->setAttribute('href',$context['categoriesBase'].$path);$links[]=$link;
                }
                $hasContent=self::addList($dom,$section,$links);
            } elseif($type==='contact-form'){
                $contact=$context['contact']??array();
                if(is_array($contact)&&is_string($contact['token']??null)&&is_string($contact['action']??null)&&brendySanitizeContentUrl($contact['action'],false)!==false){
                    $form=self::element($dom,'form');$form->setAttribute('action',$contact['action']);$form->setAttribute('method','post');$form->setAttribute('class','brendy-contact-form');
                    $token=self::element($dom,'input');$token->setAttribute('type','hidden');$token->setAttribute('name','brendy_contact');$token->setAttribute('value',$contact['token']);$form->appendChild($token);
                    foreach(array('name'=>array('text',200),'email'=>array('email',254),'message'=>array('textarea',8000),'website'=>array('text',200)) as $field=>$spec){
                        $label=self::element($dom,'label',(string)($contact[$field]??ucfirst($field)));
                        $input=self::element($dom,$spec[0]==='textarea'?'textarea':'input');
                        if($spec[0]!=='textarea')$input->setAttribute('type',$spec[0]);
                        $input->setAttribute('name','contact_'.$field);$input->setAttribute('maxlength',(string)$spec[1]);
                        if($field==='website'){$label->setAttribute('hidden','hidden');$input->setAttribute('tabindex','-1');$input->setAttribute('autocomplete','off');}
                        else $input->setAttribute('required','required');
                        $label->appendChild($input);$form->appendChild($label);
                    }
                    $button=self::element($dom,'button',(string)($contact['send']??'Send'));$button->setAttribute('type','submit');$form->appendChild($button);
                    $section->appendChild($form);$hasContent=true;
                }
            } elseif($type==='search'){
                $search=$context['search']??array();
                if(is_array($search)&&($search['active']??false)===true&&is_string($search['action']??null)&&brendySanitizeContentUrl($search['action'],false)!==false){
                    $labelText=(string)($context['searchLabel']??'Search');
                    $form=self::element($dom,'form');$form->setAttribute('action',$search['action']);$form->setAttribute('method','get');$form->setAttribute('role','search');
                    $label=self::element($dom,'label',$labelText.' ');
                    $input=self::element($dom,'input');$input->setAttribute('name','q');$input->setAttribute('type','search');
                    $input->setAttribute('maxlength','200');$input->setAttribute('minlength',(string)max(1,min(100,(int)($search['minChars']??3))));$input->setAttribute('required','required');
                    $label->appendChild($input);$form->appendChild($label);
                    $button=self::element($dom,'button',$labelText);$button->setAttribute('type','submit');$form->appendChild($button);
                    $section->appendChild($form);$hasContent=true;
                }
            }
            if(!$hasContent)$section->appendChild(self::element($dom,'p',(string)($context['emptyLabel']??'No content available')));
        }
        $result='';
        foreach(iterator_to_array($body->childNodes) as $child)$result.=$dom->saveHTML($child);
        return $result;
    }
}
