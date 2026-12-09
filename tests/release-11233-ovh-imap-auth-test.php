<?php
$root=dirname(__DIR__);$failures=[];$check=function($ok,$message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$mailbox=file_get_contents($root.'/includes/class-bcs-mailbox.php');
$parser=file_get_contents($root.'/includes/class-bcs-release-089.php');
$check(str_contains($plugin,'Version: 1.12.37')&&str_contains($plugin,"BCS_VERSION', '1.12.37'"),'Wersja 1.12.37 musi być spójna.');
$check(str_contains($mailbox,'function open_imap_connection')&&str_contains($mailbox,"'DISABLE_AUTHENTICATOR'=>['GSSAPI','NTLM','CRAM-MD5']"),'Połączenie IMAP musi pomijać mechanizmy niezgodne z OVH MX Plan.');
$check(substr_count($mailbox,'self::open_imap_connection($cfg')>=2,'Test oraz podstawowa synchronizacja muszą używać wspólnego połączenia IMAP.');
$check(substr_count($parser,'BCS_Mailbox::open_imap_connection($cfg)')>=2,'Cron, ręczna synchronizacja i naprawa wiadomości muszą używać zgodnego uwierzytelniania.');
$check(str_contains($mailbox,"'/imap/norsh'")&&str_contains($mailbox,"'/ssl'"),'Poprawka uwierzytelniania nie może wyłączać SSL ani zabezpieczeń połączenia.');
$check(str_contains($mailbox,'LOGIN/PLAIN'),'Udany test powinien wskazywać aktywny zgodny tryb uwierzytelniania.');
if($failures){fwrite(STDERR,"Release 1.12.37 OVH IMAP auth test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.37 OVH IMAP auth checks passed.\n";
