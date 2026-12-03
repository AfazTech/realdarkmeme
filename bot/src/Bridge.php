<?php
namespace StudioBot;
use Amp\Process\Process;
use Amp\TimeoutCancellation;
use function Amp\async;
use function Amp\ByteStream\buffer;
final class Bridge
{
    private string $generation='';
    public function generation(string $value): void { $this->generation=$value; }
    public function request(string $op,array $params=[]): mixed {
        $root=dirname(__DIR__,2);
        $seconds=$op==='ready_media'?720:85;
        $timeout=new TimeoutCancellation($seconds+5);
        $p=Process::start(['/usr/bin/timeout','--kill-after=5s',$seconds.'s',PHP_BINARY,$root.'/artisan','rdm:bot-bridge'],workingDirectory:$root,cancellation:$timeout);
        try {
            $p->getStdin()->write(json_encode(['op'=>$op,'generation'=>$this->generation]+$params,JSON_THROW_ON_ERROR));
            $p->getStdin()->end();
            $error=async(fn()=>buffer($p->getStderr(),$timeout,65536));
            $output=buffer($p->getStdout(),$timeout,1048576);
            $error->await($timeout);
            if($p->join($timeout)!==0)throw new \RuntimeException('Studio is unavailable.');
            $result=json_decode(trim($output),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($result)||!($result['ok']??false))throw new BotOperationException((string)($result['message']??'Operation failed.'));
            return $result['data']??null;
        } catch(BotOperationException $e){throw $e;}
        catch(\Throwable){try{$p->kill();}catch(\Throwable){} throw new \RuntimeException('Studio is unavailable.');}
    }
}
