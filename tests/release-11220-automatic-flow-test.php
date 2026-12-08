<?php
$failures=[];$check=static function(bool $ok,string $m)use(&$failures){if(!$ok)$failures[]=$m;};$root=dirname(__DIR__);
$plugin=file_get_contents($root.'/basketmania-camp-system.php');$workflow=file_get_contents($root.'/includes/class-bcs-workflow.php');$front=file_get_contents($root.'/includes/class-bcs-frontend.php');$qualification=file_get_contents($root.'/includes/class-bcs-qualification.php');$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');$crm=file_get_contents($root.'/includes/class-bcs-crm.php');
$check(str_contains($plugin,'Version: 1.12.21')&&str_contains($plugin,"BCS_VERSION', '1.12.21'")&&str_contains($plugin,'BCS_Release_11220::init()'),'Wersja 1.12.21 i inicjalizacja muszą być spójne.');
$check(str_contains($front,'BCS_Workflow::verify_form($id)')&&str_contains($front,'BCS_Workflow::send_agreement($id,true)'),'Wysłanie formularza musi automatycznie przygotować i wysłać umowę.');
$check(!str_contains($front,'name="invoice_requested"'),'Dane faktury nie mogą pozostawać w Formularzu Obozowym.');
$check(str_contains($workflow,'send_agreement(int $id, bool $automatic=false)')&&str_contains($workflow,"agreement_sent_automatically"),'Workflow musi obsługiwać automatyczną wysyłkę umowy.');
$check(str_contains($release,"['pending','accepted']")&&str_contains($release,'requires_new_signature')&&str_contains($release,"'form_verified_at'=>null"),'Organizator musi móc wycofać także podpisaną umowę i odblokować formularz.');
$check(str_contains($release,'Dodatkowy opis do KSeF')&&str_contains($release,'Domyślnie faktura jest wystawiana na głównego rodzica'),'Rodzic musi otrzymać jasne wyjaśnienie danych faktury i opisu KSeF.');
$check(str_contains($qualification,"\$role==='parent'")&&str_contains($qualification,"invite(\$id,\$card,'second_parent')"),'Drugi rodzic ma otrzymać zaproszenie dopiero po podpisie głównego rodzica.');
$check(str_contains($crm,'Przygotuj i wyślij nową umowę'),'CRM musi udostępniać ponowną wysyłkę umowy.');
if($failures){fwrite(STDERR,"Release 1.12.20 automatic flow test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.20 automatic flow checks passed.\n";
