<?php
namespace StudioBot;
use Reactor\Contracts\LoggerInterface;
/** Do not log request URLs, bot credentials, pairing payloads or private updates. */
final class SafeLogger implements LoggerInterface {
    public function info(string $message,array $context=[]): void {}
    public function debug(string $message,array $context=[]): void {}
    public function warning(string $message,array $context=[]): void { fwrite(STDERR,"Reactor warning (details withheld)\n"); }
    public function error(string $message,array $context=[]): void { fwrite(STDERR,"Reactor error (details withheld)\n"); }
    public function critical(string $message,array $context=[]): void { fwrite(STDERR,"Reactor critical error (details withheld)\n"); }
}
