<?php
declare(strict_types=1);

use Pterodactyl\Addons\GmodToolkit\Fastdl;

function bzipFixture(string $raw): string {
    $process = new \Symfony\Component\Process\Process(['/usr/bin/python3','-c','import bz2,sys;sys.stdout.buffer.write(bz2.compress(sys.stdin.buffer.read(),compresslevel=1))']);
    $process->setInput($raw);$process->mustRun();return $process->getOutput();
}

test('compressed asset uploads retain the strict inner-path allowlist', function () {
    foreach(['maps/rp_nova_casino.bsp.bz2','materials/test.vtf.bz2','models/test.dx90.vtx.bz2','sound/test.wav.bz2'] as $path){same(substr($path,0,-4),\Pterodactyl\Addons\GmodToolkit\AssetPolicy::upload($path));}
    foreach(['lua/backdoor.lua.bz2','cfg/server.cfg.bz2','addons/content.gma.bz2','maps/private.bsp.bz2','maps/test.bsp.bz2.bz2','maps/../secret.bsp.bz2','maps/test.zip.bz2'] as $path){same(null,\Pterodactyl\Addons\GmodToolkit\AssetPolicy::upload($path));}
    same(500*1024*1024,\Pterodactyl\Addons\GmodToolkit\AssetPolicy::MAX_FILE);
});

test('precompressed map publishes its exact bzip2 bytes and a canonical raw fallback without double compression', function () use ($server) {
    [$state,$source,$queue,$engine,$drain]=fastdlFixture();$raw='VBSP compressed-map fixture';$compressed=bzipFixture($raw);
    $source->files=['maps/rp_nova_casino.bsp.bz2'=>$compressed,'cfg/server.cfg.bz2'=>bzipFixture('private config')];
    $preview=readyPreview($engine,$drain);same(['maps/rp_nova_casino.bsp'],$preview['resources']);same(strlen($raw),$preview['bytes']);
    $engine->publish($server,42,$preview['preview']);$drain();$info=$engine->info($server,42);same('complete',$info['job']['status']);$token=basename(rtrim($info['url'],'/'));
    same($raw,file_get_contents($engine->download($token,'maps/rp_nova_casino.bsp')['path']));
    same($compressed,file_get_contents($engine->download($token,'maps/rp_nova_casino.bsp.bz2')['path']));
    same($info['url'].'maps/rp_nova_casino.bsp.bz2',$info['testUrl']);
    reject(fn()=>$engine->download($token,'maps/rp_nova_casino.bsp.bz2.bz2'),404);
    reject(fn()=>$engine->download($token,'cfg/server.cfg.bz2'),404);
    // Workshop export receives the raw asset path/content, never a .bz2 member.
    $preview=readyPreview($engine,$drain);$engine->buildAddon($server,42,$preview['preview'],['name'=>'Compressed map assets','description'=>'Fixture']);$drain();
    $package=$engine->info($server,42)['addon'];$download=$engine->addonDownload($server,42,$package['id']);$zip=new ZipArchive();same(true,$zip->open($download['path']));$gma=gmaRead($zip->getFromName('addon.gma'));$zip->close();
    same(['maps/rp_nova_casino.bsp'=>$raw],$gma['files']);
});

test('invalid compressed streams, conflicting source paths and empty previews cannot replace working downloads', function () use ($server) {
    [$state,$source,$queue,$engine,$drain]=fastdlFixture();$token=published($engine,$drain);
    foreach([['maps/bad.bsp.bz2'=>'bad stream'],['maps/test.bsp'=>'map','maps/test.bsp.bz2'=>bzipFixture('different map')]] as $files){
        $source->files=$files;$engine->preview($server,42);$drain();same('failed',$engine->info($server,42)['job']['status']);same('VBSP map',file_get_contents($engine->download($token,'maps/test.bsp')['path']));
    }
    $source->files=['cfg/server.cfg.bz2'=>bzipFixture('secret')];$preview=readyPreview($engine,$drain);same(0,$preview['files']);reject(fn()=>$engine->publish($server,42,$preview['preview']));
    same('VBSP map',file_get_contents($engine->download($token,'maps/test.bsp')['path']));
});

test('500 MiB source metadata is accepted and one byte over the cap is rejected before transfer', function () use ($server,$owner) {
    foreach([524288000,524288001] as $size){
        [$state,$unused,$queue,$engine,$drain]=fastdlFixture();
        $source=new class extends MemoryAssets { public int $declared=0;public function listing(\Pterodactyl\Models\Server $server,string $relative):array{$rows=parent::listing($server,$relative);foreach($rows as &$row){if($row['name']==='large.bsp'){$row['size']=$this->declared;}}return $rows;}};
        $source->files=['maps/large.bsp'=>'x'];$source->declared=$size;(new ReflectionProperty($engine,'source'))->setValue($engine,$source);
        $engine->preview($server,42);
        for($i=0;$i<2;++$i){$payload=$queue[0];$queue->offsetUnset(0);$queue->exchangeArray(array_values($queue->getArrayCopy()));$engine->step($server,$owner,$payload);}
        $job=$state->read('fastdl-server-'.$server->uuid)['job'];same($size===524288000?'running':'failed',$job['status']);same(0,$source->copies);
        if($size===524288000){same($size,$job['entries']['maps/large.bsp']['bytes']);}
    }
});

test('public base URL shows FastDL status and a working asset link without login, and protects invalid or revoked tokens', function () use ($app,$panel,$server) {
    [$state,$source,$queue,$engine,$drain]=fastdlFixture();$token=published($engine,$drain);$app->instance(Fastdl::class,$engine);
    $manifest=json_decode(file_get_contents(dirname(__DIR__).'/addon/manifest.json'),true);$registry=$panel.'/storage/app/addon-manager/registry.json';file_put_contents($registry,json_encode(['addons'=>['gmod.toolkit'=>['version'=>$manifest['version'],'manifest'=>$manifest,'enabled'=>true]]]));
    $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
    foreach(['/fastdl/'.$token,'/fastdl/'.$token.'/'] as $url){$response=$kernel->handle(\Illuminate\Http\Request::create($url,'GET'));same(200,$response->getStatusCode());same(true,str_contains($response->getContent(),'Ready: 2 published assets'));same(true,str_contains($response->getContent(),'maps/test.bsp.bz2'));}
    $response=$kernel->handle(\Illuminate\Http\Request::create('/fastdl/'.$token.'/maps/test.bsp.bz2','GET'));same(200,$response->getStatusCode());
    $key='fastdl-server-'.$server->uuid;$record=$state->read($key);$record['manifest']=[];$state->write($key,$record);
    $response=$kernel->handle(\Illuminate\Http\Request::create('/fastdl/'.$token.'/','GET'));same(200,$response->getStatusCode());same(true,str_contains($response->getContent(),'No files have been published'));
    $engine->rotate($server,true);$response=$kernel->handle(\Illuminate\Http\Request::create('/fastdl/'.$token.'/','GET'));same(404,$response->getStatusCode());
    file_put_contents($registry,json_encode(['addons'=>[]]));
});
