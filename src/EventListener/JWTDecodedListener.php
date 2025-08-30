<?php
namespace App\EventListener;

use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Predis\Client as RedisClient;

class JWTDecodedListener
{
    private $redis;

    public function __construct(RedisClient $redis)
    {
        $this->redis = $redis;
    }

    public function onJWTDecoded(JWTDecodedEvent $event)
    {
        $payload = $event->getPayload();
        $token = $event->getToken();

        if ($this->redis->get('blacklist:' . sha1($token))) {
            $event->markAsInvalid();
        }
    }
}
