<?php
$root=dirname(__DIR__);$failures=[];$check=function($ok,$message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$db=file_get_contents($root.'/includes/class-bcs-db.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$check(str_contains($plugin,'Version: 1.12.37')&&str_contains($plugin,"BCS_VERSION', '1.12.37'"),'Wersja 1.12.37 musi być spójna.');
$check(str_contains($db,"DB_VERSION = '1.12.37'"),'Wersja schematu musi wymusić naprawę tabeli po aktualizacji.');
foreach(['special_educational_needs','medical_notes','dietary_notes','vaccination_tetanus','vaccination_diphtheria','vaccination_other','child_address','billing_parent_confirmed_at'] as $column){
    $check(str_contains($db,$column),'Główny schemat zgłoszeń musi zawierać kolumnę '.$column.'.');
    $check(str_contains($release,"'{$column}'=>"),'Migracja naprawcza musi kontrolować kolumnę '.$column.'.');
}
$check(str_contains($release,'qualification_schema_repair_failed_11235'),'Błąd naprawy schematu musi być zapisany w logu.');
$check(str_contains($release,'parent_qualification_data_save_failed_11235'),'Błąd zapisu danych karty musi być zapisany w logu.');
if($failures){fwrite(STDERR,"Release 1.12.37 qualification data save test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.37 qualification data save checks passed.\n";
