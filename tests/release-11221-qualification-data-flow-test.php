<?php
$failures=[];$check=static function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};$root=dirname(__DIR__);
$front=file_get_contents($root.'/includes/class-bcs-frontend.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$qualification=file_get_contents($root.'/includes/class-bcs-qualification.php');
$formPdf=file_get_contents($root.'/includes/class-bcs-release-060.php');
$css=file_get_contents($root.'/assets/css/front.css');
$campForm=substr($front,strpos($front,'<form class="bcs-camp-form"'),strpos($front,'</form>',strpos($front,'<form class="bcs-camp-form"'))-strpos($front,'<form class="bcs-camp-form"'));
foreach(['name="child_address"','name="special_educational_needs"','name="medical_notes"','name="dietary_notes"','name="vaccination_tetanus"','name="vaccination_diphtheria"','name="vaccination_other"'] as $removed)$check(!str_contains($campForm,$removed),'Formularz obozowy nadal zawiera '.$removed);
$check(str_contains($release,'SAVE_QUALIFICATION_DATA')&&str_contains($release,"'qualification_data'=>1")&&str_contains($release,'Dane do karty kwalifikacyjnej'),'Po danych faktury musi wystąpić osobny krok danych karty.');
$check(str_contains($release,"'billing_parent_confirmed_at'=>null")&&str_contains($release,"\$fields['billing_parent_confirmed_at']=BCS_Utils::now()"),'Dane faktury nie mogą uruchamiać karty przed zapisaniem danych kwalifikacyjnych.');
$check(str_contains($release,'$signing_url=BCS_Qualification::payment_received($id)')&&str_contains($release,'wp_safe_redirect($signing_url)'),'Główny rodzic musi przejść bezpośrednio do podpisu karty.');
$check(str_contains($qualification,'public static function payment_received(int $id): ?string')&&str_contains($qualification,'private static function invite(int $id,array &$card,string $role): string'),'Utworzenie karty musi zwracać bezpieczny link głównego rodzica.');
$check(str_contains($qualification,"\$role==='parent'")&&str_contains($qualification,"invite(\$id,\$card,'second_parent')"),'Zaproszenie drugiego rodzica musi pozostać sekwencyjne.');
$check(!str_contains($formPdf,"'Zdrowie, żywienie i szczepienia' =>")&&!str_contains($formPdf,"['Adres uczestnika', self::participant_address"),'PDF formularza obozowego nie może zawierać przeniesionych pól.');
$check(str_contains($css,'.bcs-parent-dashboard .bcs-status-card{padding:12px 16px}')&&str_contains($css,'.bcs-status-card p{margin:0;font-size:13px'),'Nagłówek Status musi mieć minimalną wysokość.');
if($failures){fwrite(STDERR,"Release 1.12.21 qualification data flow FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.21 qualification data flow checks passed.\n";
