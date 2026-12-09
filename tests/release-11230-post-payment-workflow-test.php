<?php
$root=dirname(__DIR__);$failures=[];
$check=static function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$deposits=file_get_contents($root.'/includes/class-bcs-deposits.php');
$payments=file_get_contents($root.'/includes/class-bcs-payments.php');
$frontend=file_get_contents($root.'/includes/class-bcs-frontend.php');
$workflow=file_get_contents($root.'/includes/class-bcs-workflow.php');
$check(str_contains($plugin,'Version: 1.12.36')&&str_contains($plugin,"BCS_VERSION', '1.12.36'"),'Wersja 1.12.36 musi być spójna.');
$check(str_contains($workflow,"'billing_pending'=>'Pełna wpłata – oczekuje na dane do faktury'")&&str_contains($workflow,"'qualification_data_pending'=>'Faktura utworzona – oczekuje na dane karty'"),'Workflow musi mieć oddzielne etapy danych faktury i danych karty.');
$check(str_contains($release,'function start_post_payment')&&str_contains($release,"'status'=>'billing_pending'")&&str_contains($release,"'next_step'=>'billing'"),'Pełna wpłata musi rozpoczynać etap danych do faktury.');
$check(str_contains($deposits,'BCS_Release_11220::start_post_payment($id)')&&!str_contains($deposits,'BCS_Qualification::payment_received($id);'),'Księgowanie przelewu nie może bezpośrednio tworzyć karty.');
$check(str_contains($payments,'$became_paid')&&str_contains($payments,'BCS_Release_11220::start_post_payment($registration_id)')&&!str_contains($payments,'if ($paid) BCS_Qualification::payment_received'),'Stripe nie może bezpośrednio tworzyć karty ani cofać etapu przy duplikacie webhooka.');
$check(str_contains($release,"['status'=>'qualification_data_pending'")&&str_contains($release,'$fields[\'billing_parent_confirmed_at\']=BCS_Utils::now()'),'Dopiero po fakturze mają być zbierane dane karty.');
$check(strpos($frontend,"billing_source??'')!=='parent_after_payment'")<strpos($frontend,"str_starts_with((string)\$r->status,'card_')"),'Status danych do faktury musi mieć pierwszeństwo przed historycznym statusem karty.');
$check(str_contains($frontend,"\$qualification_done=\$qualification_data_saved&&\$qualification")&&str_contains($frontend,"'Po danych do faktury'")&&str_contains($frontend,'$invoice_ready=$billing_submitted'),'Postęp nie może oznaczać faktury ani karty jako ukończonej przed przejściem wymaganych etapów.');
if($failures){fwrite(STDERR,"Release 1.12.36 post-payment workflow test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.36 post-payment workflow checks passed.\n";
