<?php
$root = dirname(__DIR__);
$plugin = file_get_contents($root.'/basketmania-camp-system.php');
$communications = file_get_contents($root.'/includes/class-bcs-communications.php');
$engine = file_get_contents($root.'/includes/class-bcs-communication-engine.php');
$settings = file_get_contents($root.'/includes/class-bcs-notification-settings.php');
$frontend = file_get_contents($root.'/includes/class-bcs-frontend.php');
$release = file_get_contents($root.'/includes/class-bcs-release-096.php');
$failed = false;
$check = static function (bool $condition, string $message) use (&$failed): void {
    echo ($condition ? "OK: " : "FAIL: ").$message.PHP_EOL;
    if (!$condition) $failed = true;
};

$check(str_contains($plugin, 'Version: 1.12.31') && str_contains($plugin, "BCS_VERSION', '1.12.31'"), 'Wersja 1.12.31 jest spójna.');
$check(str_contains($communications, "'organizer_new_registration' => [") && str_contains($communications, 'Nowy zapisany uczestnik'), 'Powiadomienie Organizatora ma edytowalny szablon.');
$check(str_contains($communications, 'o.email organizer_email') && str_contains($communications, 'o.phone organizer_phone'), 'Dane kontaktowe są pobierane od Organizatora przypisanego do turnusu.');
$check(str_contains($communications, 'BCS_Mailer::send($email') && str_contains($communications, 'BCS_SMS::send($phone'), 'Powiadomienie używa kanałów e-mail i SMS.');
$check(str_contains($settings, "'organizer_new_registration' =>") && str_contains($settings, "'default'=>'both'") && str_contains($settings, "'once'=>true"), 'Kanały powiadomienia są konfigurowalne, a duplikaty blokowane.');
$check(str_contains($engine, 'function send_to_organizer') && str_contains($engine, 'already_sent($registration_id, $template_key)'), 'Centralny silnik obsługuje jednorazową wysyłkę do Organizatora.');
$needle = "send_to_organizer(\$id, 'organizer_new_registration', 'both')";
$check(str_contains($release, $needle) && str_contains(str_replace(' ', '', $frontend), str_replace(' ', '', $needle)), 'Obie ścieżki formularza wstępnego uruchamiają powiadomienie.');

exit($failed ? 1 : 0);
