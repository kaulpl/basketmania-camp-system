<?php
declare(strict_types=1);
$root=dirname(__DIR__);$failures=[];$check=static function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=(string)file_get_contents($root.'/basketmania-camp-system.php');
$documents=(string)file_get_contents($root.'/includes/class-bcs-documents.php');
$qualification=(string)file_get_contents($root.'/includes/class-bcs-qualification.php');
$invoices=(string)file_get_contents($root.'/includes/class-bcs-invoices.php');
$release=(string)file_get_contents($root.'/includes/class-bcs-release-11220.php');
$check(str_contains($plugin,'Version: 1.12.38')&&str_contains($plugin,"BCS_VERSION', '1.12.38'"),'Wersja 1.12.38 musi być spójna.');
$check(str_contains($documents,"\$id.'-umowa-basketmaniacamp-podpisana.pdf'")&&str_contains($documents,"'agreement_signed'=>\$id.'-umowa-basketmaniacamp-podpisana.pdf'"),'Podpisana umowa musi mieć ustaloną nazwę z ID zgłoszenia.');
$check(str_contains($documents,"\$id.'-karta-kwalifikacyjna-podpisana.pdf'")&&str_contains($qualification,'-karta-kwalifikacyjna-podpisana.pdf'),'Podpisana karta musi mieć ustaloną nazwę z ID zgłoszenia.');
$check(str_contains($documents,"self::clean_name(str_replace('/','-',\$number).'.pdf')")&&str_contains($invoices,"sanitize_file_name(str_replace('/','-',\$row->invoice_number).'.pdf')"),'Nazwa pobieranej faktury musi wynikać wyłącznie z numeru faktury.');
$check(str_contains($invoices,"\$html=BCS_Document_Engine::html_document('Faktura '.\$number,\$body)")&&!str_contains($invoices,"<strong>Zgłoszenie nr '.\$registration_id"),'Nagłówek faktury PDF nie może zawierać numeru zgłoszenia.');
$check(str_contains($release,'data-individual=')&&str_contains($release,"select.value==='company'?{}:individual")&&str_contains($release,"fields=['billing_name','billing_street','billing_postal_code','billing_city','billing_nip','billing_ksef_description']"),'Zmiana na firmę musi czyścić formularz, a powrót na osobę prywatną odtwarzać pierwotne dane rodzica.');
if($failures){fwrite(STDERR,"Release 1.12.38 document names and invoice form test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.38 document names and invoice form checks passed.\n";
