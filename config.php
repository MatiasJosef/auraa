<?php
$cfg = [
    'db' => [
        'driver'  => 'mysql',
        'host'    => 'localhost',
        'name'    => 'up',     // имя базы данных
        'user'    => 'up',      // пользователь БД
        'pass'    => 'Nikita_plotnikov0205', // пароль пользователя БД
        'charset' => 'utf8mb4',
        'sqlite_path' => dirname(__DIR__) . '/preview-data/site.sqlite',
    ],

    'brand'        => 'aura•sites',
    'site_url'     => 'https://up.aura-assistant.ru',
    'upload_max_mb'=> 6,     // максимальный размер загружаемой картинки
    'debug'        => false, // true — показывать ошибки PHP
];

if (getenv('AURA_PREVIEW') === '1') {
    $cfg['db']['driver'] = 'sqlite';
    $cfg['debug'] = true;
    if (!is_dir(dirname(__DIR__) . '/preview-data')) {
        @mkdir(dirname(__DIR__) . '/preview-data', 0755, true);
    }
}

return $cfg;
