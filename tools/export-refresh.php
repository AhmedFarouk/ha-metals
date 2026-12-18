<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
\HM5\Core\Schema::assertReady();
$result=\HM5\Integration\ExportRefresh::tick(true);
echo json_encode($result,JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($result['state']==='error'?1:0);
