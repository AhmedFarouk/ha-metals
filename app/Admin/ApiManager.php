<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\{Config,Logger,Response,Security,SiteSettings,View};
use HM5\Integration\ExportProfiles;

final class ApiManager
{
    public static function route(string $path,string $method,string $base,AdminService $admin):void
    {
        if(!in_array($path,['/admin/api','/admin/api/save','/admin/api/delete'],true))return;
        // This route is reached only after the application's existing admin guard.
        Security::requireAdmin();
        $ui=($_GET['ui']??$_POST['ui']??'ar')==='en'?'en':'ar';
        $home=$base.'/admin/api';
        if($path==='/admin/api'&&$method==='GET'){
            $edit=null;$notice=($_GET['notice']??'');$profiles=[];$failure=false;
            try{
                $profiles=ExportProfiles::all();
                if(isset($_GET['edit'])){$edit=ExportProfiles::find($_GET['edit']);if(!$edit)$notice='missing';}
            }catch(\InvalidArgumentException){$notice='missing';}
            catch(\Throwable $e){Logger::error('api_profiles_load_failed',['type'=>get_class($e)]);$failure=true;}
            Response::html(View::render('admin_api',compact('base','ui','edit','profiles','notice','failure')+[
                'origin'=>SiteSettings::publicUrl(),
                'refreshEnabled'=>Config::bool('EXPORT_AUTO_REFRESH_ENABLED',true)&&Config::bool('COLLECTOR_ENABLED',true)
            ]));
        }
        if($method==='POST'&&$path!=='/admin/api'){
            if(!Security::checkCsrf())Response::html('<h1>419 CSRF</h1>',419);
            $params=['ui'=>$ui];
            try{
                if($path==='/admin/api/save'){
                    $id=ExportProfiles::save($_POST);
                    $admin->logAction('api_profile_save','api_profile',null,['profile'=>$id]);
                    $params+=['edit'=>$id,'notice'=>'saved'];
                }else{
                    $id=ExportProfiles::id($_POST['id']??null);ExportProfiles::delete($id);
                    $admin->logAction('api_profile_delete','api_profile',null,['profile'=>$id]);
                    $params['notice']='deleted';
                }
            }catch(\InvalidArgumentException $e){
                $params['notice']='invalid';
                if($path==='/admin/api/save'){try{$params['edit']=ExportProfiles::id($_POST['id']??null);}catch(\InvalidArgumentException){}}
            }catch(\Throwable $e){
                Logger::error('api_profile_write_failed',['type'=>get_class($e)]);$params['notice']='error';
            }
            Response::redirect($home.'?'.http_build_query($params),303);
        }
        header('Allow: '.($path==='/admin/api'?'GET':'POST'));Response::html('<h1>405</h1>',405);
    }
}
