<?php
declare(strict_types=1);
$root=dirname(__DIR__);$failures=[];$check=static function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=(string)file_get_contents($root.'/basketmania-camp-system.php');
$qualification=(string)file_get_contents($root.'/includes/class-bcs-qualification.php');
$release=(string)file_get_contents($root.'/includes/class-bcs-release-11220.php');
$fa3=(string)file_get_contents($root.'/includes/class-bcs-ksef-fa3.php');
$check(str_contains($plugin,'Version: 1.12.38')&&str_contains($plugin,"BCS_VERSION', '1.12.38'"),'Wersja 1.12.38 musi być spójna.');
$check(str_contains($qualification,"['download','view','signing_context','status']")&&str_contains($qualification,"if (\$op==='status')"),'Endpoint karty musi udostępniać autoryzowany status w tle.');
$check(str_contains($qualification,"'complete'=>self::invoice_signatures_complete(\$id)")&&str_contains($qualification,"'stage'=>self::stage(\$card)"),'Status musi potwierdzać komplet podpisów, w tym Organizatora.');
$check(str_contains($release,"BCS_Qualification::url(\$qualificationId,(string)\$context['role'],(string)\$context['token'],'status')"),'Sprawdzanie statusu musi używać tokenu konkretnego zgłoszenia.');
$check(str_contains($release,"fetch(statusUrl,{credentials:'same-origin',cache:'no-store',referrerPolicy:'no-referrer'})")&&str_contains($release,"result?.success&&result.data?.complete===true)window.location.reload()"),'Panel ma odpytywać w tle i przeładować się dopiero po komplecie podpisów.');
$check(!str_contains($release,'window.setTimeout(()=>window.location.reload(),12000)'),'Nie wolno okresowo przeładowywać całej strony.');
$check(str_contains($fa3,"'TEST-Z'.(int)\$row->registration_id.'-F'.(int)\$row->id"),'Anonimowy numer faktury TEST musi być unikalny dla zgłoszenia i faktury.');
$check(!str_contains($fa3,"? 'TEST' : (string)\$row->invoice_number"),'Wszystkie faktury testowe nie mogą mieć identycznego numeru TEST.');
if($failures){fwrite(STDERR,"Release 1.12.38 background status and unique KSeF test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.38 background status and unique KSeF checks passed.\n";
