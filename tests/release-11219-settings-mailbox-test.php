<?php
$failures=[];
$check=static function(bool $ok,string $message)use(&$failures):void{if(!$ok)$failures[]=$message;};
$plugin=file_get_contents(__DIR__.'/../basketmania-camp-system.php');
$release=file_get_contents(__DIR__.'/../includes/class-bcs-release-100.php');
$mailbox=file_get_contents(__DIR__.'/../includes/class-bcs-mailbox.php');
$parser=file_get_contents(__DIR__.'/../includes/class-bcs-release-089.php');

$check(preg_match('/Version: ([0-9.]+)/',$plugin,$header)===1&&preg_match("/BCS_VERSION', '([0-9.]+)'/",$plugin,$constant)===1&&$header[1]===$constant[1]&&version_compare($header[1],'1.12.19','>='),'Wersja 1.12.19 lub nowsza powinna być spójna.');
$check(str_contains($release,"remove_action(\$hook, [BCS_Admin::class, 'settings'])"),'Zastępczy ekran Ustawień musi odpiąć pierwotny renderer WordPressa.');
$check(str_contains($mailbox,'public static function imap_settings(): array'),'Moduł Poczta musi mieć jedno źródło ustawień IMAP.');
$check(str_contains($mailbox,'public static function imap_connection_config(): array'),'Połączenie IMAP musi powstawać ze znormalizowanych ustawień.');
$check(str_contains($mailbox,"\$settings = self::imap_settings();")&&str_contains($mailbox,"\$cfg=self::imap_connection_config()"),'Cron oraz synchronizacja Poczty muszą korzystać ze wspólnej konfiguracji.');
$check(str_contains($parser,'return BCS_Mailbox::imap_connection_config();'),'Aktywny parser poczty 0.89 musi pobierać dane z tej samej konfiguracji.');
$check(!str_contains($parser,"get_option('bcs_settings'"),'Parser poczty nie może utrzymywać osobnej kopii odczytu ustawień IMAP.');
$check(str_contains($mailbox,'Aktywna skrzynka z Ustawień:'),'Panel Poczta powinien potwierdzać używaną konfigurację bez ujawniania hasła.');

if($failures){fwrite(STDERR,"Release 1.12.19 settings and mailbox integration test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}
echo "Release 1.12.19 settings and mailbox integration checks passed.\n";
