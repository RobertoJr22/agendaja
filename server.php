<?php

// Router para o servidor embutido do PHP (php -S): serve ficheiros de public/ e envia o resto para o Laravel.
$public = __DIR__.'/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if ($uri !== '/' && is_file($public.$uri)) {
    return false;
}

require_once $public.'/index.php';
