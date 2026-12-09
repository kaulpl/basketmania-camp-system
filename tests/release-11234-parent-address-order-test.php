<?php
$root=dirname(__DIR__);$failures=[];$check=function($ok,$message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$frontend=file_get_contents($root.'/includes/class-bcs-frontend.php');
$check(str_contains($plugin,'Version: 1.12.37')&&str_contains($plugin,"BCS_VERSION', '1.12.37'"),'Wersja 1.12.37 musi być spójna.');
$formStart=strpos($frontend,'<section class="bcs-form-section"><h3>Pierwszy rodzic');
$form=$formStart===false?'':substr($frontend,$formStart,5000);
$parentFields=strpos($form,'BCS_Qualification::parent_fields($r)');
foreach(['parent_postal_code','parent_city','parent_street','parent_house_number'] as $field){
    $position=strpos($form,'name="'.$field.'"');
    $check($position!==false&&$parentFields!==false&&$position<$parentFields,'Pole '.$field.' musi znajdować się przed sekcją drugiego rodzica.');
}
$check(str_contains($form,'name="parent_address"')&&strpos($form,'name="parent_address"')<$parentFields,'Ukryte pole adresu również musi poprzedzać sekcję drugiego rodzica.');
if($failures){fwrite(STDERR,"Release 1.12.37 parent address order test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.37 parent address order checks passed.\n";
