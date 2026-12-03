<?php
declare(strict_types=1);

namespace App\Services\Senders;

use App\Models\Sender;
use Neili\{Client,Media,Settings};
use RuntimeException;

final class TelegramSender
{
    public function send(Sender $sender, string $path, string $caption, string $destination): int
    {
        if ($sender->type !== 'telegram' || !$sender->token) throw new PreparationFailed('Telegram sender is not configured.');
        if (mb_strlen($caption) > 1024) throw new PreparationFailed('Telegram caption exceeds 1,024 characters.');
        $api = (string) ($sender->api_url ?: config('realdarkmeme.bot_api_url'));
        $prepared=null;
        $artwork=null;
        try {
            $artwork=app(TelegramVideoCover::class)->prepare($path);
            if ($api === 'https://api.telegram.org/bot') {
                $prepared=app(TelegramUploadVideo::class)->prepare($path);
            }
            $client = new Client((new Settings())->setAccessToken($sender->token)->setApiUrl($api)->setTimeout(900,15));
            $response = $client->sendVideo($destination,new Media($prepared['path']??$path),caption:$caption,
                duration:$prepared['duration']??null,width:$prepared['width']??null,height:$prepared['height']??null,
                thumbnail:new Media($artwork['thumbnail']),cover:new Media($artwork['cover']),
                supportsStreaming:true)->await();
        } finally {
            if($prepared&&is_file($prepared['path']))unlink($prepared['path']);
            foreach($artwork??[] as $file)if(is_file($file))unlink($file);
        }
        $result = $response['result'] ?? $response;
        if (!is_array($result) || !is_numeric($result['message_id'] ?? null))
            throw new RuntimeException('Telegram did not return a message ID.');
        return (int) $result['message_id'];
    }
}
