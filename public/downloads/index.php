<?php
// Safety fallback: never expose directory listing; forward /downloads/ to front controller
require dirname(__DIR__) . '/index.php';
