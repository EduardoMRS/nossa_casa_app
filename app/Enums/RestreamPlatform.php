<?php

namespace App\Enums;

enum RestreamPlatform: string
{
    case YOUTUBE = 'youtube';
    case FACEBOOK = 'facebook';
    case INSTAGRAM = 'instagram';
    case TWITCH = 'twitch';
    case CUSTOM = 'custom';

    public function defaultRtmpUrl(): ?string
    {
        return match ($this) {
            self::YOUTUBE => 'rtmp://a.rtmp.youtube.com/live2',
            self::FACEBOOK => 'rtmps://live-api-s.facebook.com:443/rtmp/',
            self::INSTAGRAM => 'rtmps://live-upload.instagram.com:443/rtmp/',
            self::TWITCH => 'rtmp://live.twitch.tv/app',
            self::CUSTOM => null,
        };
    }
}
