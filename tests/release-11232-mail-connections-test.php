<?php
$root=dirname(__DIR__);$failures=[];$check=function($ok,$message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$admin=file_get_contents($root.'/includes/class-bcs-admin.php');
$mailbox=file_get_contents($root.'/includes/class-bcs-mailbox.php');
$newsletter=file_get_contents($root.'/includes/class-bcs-release-100.php');
$css=file_get_contents($root.'/assets/admin.css');
$check(str_contains($plugin,'Version: 1.12.38')&&str_contains($plugin,"BCS_VERSION', '1.12.38'"),'Wersja 1.12.38 musi być spójna.');
$check(str_contains($admin,'Hasło SMTP jest zapisane')&&str_contains($admin,'Hasło IMAP jest zapisane'),'Ustawienia muszą pokazywać stan zapisania haseł SMTP i IMAP.');
$check(str_contains($newsletter,'Hasło SMTP newslettera jest zapisane'),'Newsletter musi pokazywać stan zapisania hasła.');
$check(str_contains($mailbox,'function test_connection()')&&str_contains($admin,'Sprawdź połączenie IMAP'),'Musi istnieć osobny test zapisanego połączenia IMAP.');
$check(str_contains($mailbox,"'/imap/norsh'")&&str_contains($mailbox,'imap_last_error'),'Połączenie IMAP musi używać bezpiecznych flag i zwracać błąd serwera.');
$check(str_contains($mailbox,'notice-error')&&str_contains($mailbox,"\$last['message']"),'Błąd synchronizacji nie może być pokazywany jako sukces.');
$check(str_contains($newsletter,'bcs_last_newsletter_test_result')&&str_contains($newsletter,'BCS_Mailer::last_error()'),'Test newslettera musi zachować szczegółowy błąd SMTP.');
$check(str_contains($css,'.bcs-secret-state.is-saved')&&str_contains($css,'.bcs-secret-state.is-missing'),'Status hasła musi mieć czytelne style.');
if($failures){fwrite(STDERR,"Release 1.12.38 mail connections test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.38 mail connections checks passed.\n";
