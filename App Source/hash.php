<?php
set_time_limit(300000);

$password = '1qaz';
$playersCount = 400;

for ($i = 1; $i <= $playersCount; $i++) {
    $name = 'player_' . $i;
    $hash = password_hash($password, PASSWORD_DEFAULT);

    echo "('" . $name . "', '" . $hash . "'),<br>";
}
