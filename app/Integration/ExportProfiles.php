<?php
declare(strict_types=1);
namespace HM5\Integration;

use HM5\Core\Db;

/** Saved public export configurations, stored in the existing settings table.
 * The identifier is public, not an API secret. No change to legacy direct URLs.
 */
final class ExportProfiles
{
    private const PREFIX='api_export_profile.';
    public static function id(mixed $value):string
    {
        if(!is_string($value)||!preg_match('/\A[a-f0-9]{24}\z/D',$value))throw new \InvalidArgumentException('invalid_profile');
        return $value;
    }
    /** Canonical public query from actual validated API parameters. */
    public static function query(array $input):array
    {
        $o=PriceExport::options($input);
        $q=['country'=>$o['country'],'assets'=>$o['assets']?implode(',',$o['assets']):'none','lang'=>$o['lang'],'fx'=>$o['fx']];
        foreach($o['assets'] as $a){$q[$a.'_purity']=$o['purities'][$a];$q[$a.'_metrics']=implode(',',$o['metrics_by_asset'][$a]);}
        if($o['fx']==='1')$q['fx_fields']=implode(',',$o['fx_fields']);
        return $q;
    }
    /** Form checkboxes map to individual metric groups. Empty groups are excluded. */
    public static function fromForm(array $input):array
    {
        $q=['country'=>$input['country']??'','lang'=>$input['lang']??'','assets'=>'none','fx'=>'0'];$assets=[];
        foreach(['gold','silver','fx'] as $group){
            $fields=$input[$group.'_fields']??[];
            $allowed=$group==='fx'?PriceExport::FX_FIELDS:PriceExport::METRICS;
            if(!is_array($fields)||count($fields)>count($allowed))throw new \InvalidArgumentException('invalid_fields');
            foreach($fields as $f)if(!is_string($f)||!in_array($f,$allowed,true))throw new \InvalidArgumentException('invalid_fields');
            if(!$fields)continue;
            if($group==='fx'){$q['fx']='1';$q['fx_fields']=implode(',',$fields);}
            else{$assets[]=$group;$q[$group.'_purity']=$input[$group.'_purity']??'';$q[$group.'_metrics']=implode(',',$fields);}
        }
        if($assets)$q['assets']=implode(',',$assets);
        return self::query($q);
    }
    private static function decode(array $row):array
    {
        $id=self::id(substr($row['setting_key'],strlen(self::PREFIX)));
        $value=json_decode($row['setting_value'],true,16,JSON_THROW_ON_ERROR);
        if(!is_array($value)||!is_string($value['name']??null)||!is_bool($value['enabled']??null)||!is_array($value['query']??null))throw new \UnexpectedValueException('invalid_profile_data');
        return ['id'=>$id,'name'=>$value['name'],'enabled'=>$value['enabled'],'query'=>self::query($value['query']),'updated_at'=>$row['updated_at']];
    }
    public static function all():array
    {
        $p=Db::pdo()->prepare("SELECT setting_key,setting_value,updated_at FROM hm5_settings WHERE LEFT(setting_key,?)=? ORDER BY updated_at DESC,setting_key");
        $p->execute([strlen(self::PREFIX),self::PREFIX]);$out=[];
        foreach($p->fetchAll() as $row)$out[]=self::decode($row);
        return $out;
    }
    public static function find(mixed $id):?array
    {
        $id=self::id($id);
        $p=Db::pdo()->prepare('SELECT setting_key,setting_value,updated_at FROM hm5_settings WHERE setting_key=?');
        $p->execute([self::PREFIX.$id]);$row=$p->fetch();
        return $row?self::decode($row):null;
    }
    public static function save(array $form):string
    {
        $id=$form['id']??'';$new=$id==='';$id=$new?bin2hex(random_bytes(12)):self::id($id);
        $name=$form['name']??'';
        if(!is_string($name)||trim($name)===''||strlen($name)>240||!preg_match('//u',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new \InvalidArgumentException('invalid_name');
        $enabled=$form['enabled']??'0';if(!in_array($enabled,['0','1'],true))throw new \InvalidArgumentException('invalid_status');
        $json=json_encode(['name'=>trim($name),'enabled'=>$enabled==='1','query'=>self::fromForm($form)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        Db::tx(static function(\PDO $pdo)use($id,$new,$json):void{
            $key=self::PREFIX.$id;
            if($new){
                $p=$pdo->prepare('INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW())');$p->execute([$key,$json]);
            }else{
                $p=$pdo->prepare('SELECT setting_key FROM hm5_settings WHERE setting_key=? FOR UPDATE');$p->execute([$key]);if(!$p->fetchColumn())throw new \InvalidArgumentException('profile_unavailable');
                $p=$pdo->prepare('UPDATE hm5_settings SET setting_value=?,updated_at=NOW() WHERE setting_key=?');$p->execute([$json,$key]);
            }
        });
        return $id;
    }
    public static function delete(mixed $id):void
    {
        $p=Db::pdo()->prepare('DELETE FROM hm5_settings WHERE setting_key=?');$p->execute([self::PREFIX.self::id($id)]);
        if($p->rowCount()!==1)throw new \InvalidArgumentException('profile_unavailable');
    }
}
