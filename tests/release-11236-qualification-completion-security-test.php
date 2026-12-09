<?php
$root=dirname(__DIR__);$failures=[];$check=function($ok,$message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$qualification=file_get_contents($root.'/includes/class-bcs-qualification.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$documents=file_get_contents($root.'/includes/class-bcs-documents.php');
$engine=file_get_contents($root.'/includes/class-bcs-document-engine.php');
$invoices=file_get_contents($root.'/includes/class-bcs-invoices.php');
$check(str_contains($plugin,'Version: 1.12.38')&&str_contains($plugin,"BCS_VERSION', '1.12.38'"),'Wersja 1.12.38 musi być spójna.');
$check(str_contains($qualification,"['parent','second_parent']")&&str_contains($qualification,"['parent']")&&str_contains($qualification,"'document_hash'"),'Status karty musi wymagać podpisów i zgodnego skrótu wszystkich wymaganych osób.');
$check(str_contains($qualification,'invoice_signatures_complete($id)')&&str_contains($qualification,'private static function download(int $id,array $card)'),'PDF karty nie może być dostępny przed pełną weryfikacją podpisów.');
$check(substr_count($release,'BCS_Qualification::portal_context()')>=2,'Widok ukończenia i odświeżanie statusu muszą autoryzować indywidualny link karty.');
$check(str_contains($release,'invoice_signatures_complete((int)$r->id)'),'Finalny widok musi używać pełnej weryfikacji podpisów.');
$check(str_contains($documents,'$id.\'|\'.$registration_token.\'|\'.$document')&&str_contains($documents,"'access_token'=>\$token")&&str_contains($documents,'hash_equals((string)$r->public_token,$access)'),'Pobranie dokumentu musi wymagać tokenów przypisanych do konkretnego zgłoszenia.');
$check(str_contains($engine,"string \$portal_token=''")&&str_contains($engine,'$portal_token)'),'Silnik dokumentów musi przekazywać token Panelu Rodzica.');
$check(str_contains($documents,"\$id.'-karta-kwalifikacyjna-podpisana.pdf'")&&str_contains($qualification,'(int)$id')&&str_contains($qualification,'-karta-kwalifikacyjna-podpisana.pdf'),'Nazwy plików karty muszą zawierać numer zgłoszenia.');
$check(str_contains($documents,'zgłoszenie nr \'')&&str_contains($qualification,'Zgłoszenie nr ')&&!str_contains($invoices,"<strong>Zgłoszenie nr "),'Formularz, umowa i karta muszą zachować identyfikator zgłoszenia, ale faktura nie może go mieć w nagłówku.');
if($failures){fwrite(STDERR,"Release 1.12.38 qualification completion security test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.38 qualification completion security checks passed.\n";
