<?php
$root=dirname(__DIR__);$failures=[];$check=static function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$frontend=file_get_contents($root.'/includes/class-bcs-frontend.php');
$css=file_get_contents($root.'/assets/css/front.css');
$check(str_contains($plugin,'Version: 1.12.38')&&str_contains($plugin,"BCS_VERSION', '1.12.38'"),'Wersja 1.12.38 musi być spójna.');
$check(str_contains($release,"\$qualificationId=absint(\$_GET['qualification']??0)")&&str_contains($release,"WHERE id=%d',\$qualificationId"),'Układ bieżącego kroku musi obsługiwać indywidualny link karty.');
$check(str_contains($frontend,"'bcs-qualification-context'")&&str_contains($css,'.bcs-qualification-context .bcs-parent-grid main>section:not(.bcs-status-card):not(.bcs-qualification-signing)'),'Tryb karty musi ukrywać zakończone moduły Umowy i Płatności.');
$check(str_contains($release,"in_array((string)\$r->status,['card_parents','card_organizer'],true)")&&str_contains($release,'window.setInterval(checkStatus,12000)'),'Widok karty musi okresowo sprawdzać podpis Organizatora w tle.');
$check(!str_contains($release,'window.setTimeout(()=>window.location.reload(),12000)'),'Panel nie może przeładowywać strony przed kompletem podpisów.');
$check(substr_count($release,'$qualificationId')>=5&&str_contains($release,'.bcs-completed-documents-11224'),'Po podpisaniu karty indywidualny link musi wyświetlić finalny widok dokumentów.');
$check(str_contains($css,'background:linear-gradient(112deg,#081426')&&str_contains($css,'border-bottom:3px solid #f97316')&&str_contains($css,'.bcs-parent-header-modern .bcs-parent-title h2{color:#fff}'),'Nagłówek Panelu Rodzica musi być granatowy z delikatnym pomarańczowym akcentem.');
if($failures){fwrite(STDERR,"Release 1.12.38 qualification panel test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.38 qualification panel checks passed.\n";
