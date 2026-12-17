<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Telegram single-book publishing
    |--------------------------------------------------------------------------
    |
    | The manual "Send to Telegram" admin action uses these environment-backed
    | settings. Leave the bot token and channel empty until the owner supplies
    | real values; the action reports the missing configuration instead of
    | sending. A separate test channel can be configured so verification never
    | posts to the live channel: when TELEGRAM_TEST_CHANNEL is non-empty it
    | takes precedence over the main channel.
    |
    */

    'bot_token' => env('TELEGRAM_BOT_TOKEN'),

    'channel' => env('TELEGRAM_CHANNEL'),

    'test_channel' => env('TELEGRAM_TEST_CHANNEL'),

];
