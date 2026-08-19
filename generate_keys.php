<?php
putenv('OPENSSL_CONF=e:\xampp\apache\conf\openssl.cnf');
require 'vendor/autoload.php';
$vapid = Minishlink\WebPush\VAPID::createVapidKeys();
$content = "<?php\nreturn " . var_export($vapid, true) . ";\n";
file_put_contents('config/push_keys.php', $content);
echo "Keys generated successfully.\n";
