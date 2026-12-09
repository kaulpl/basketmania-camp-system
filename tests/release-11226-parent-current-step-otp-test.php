<?php
$failures=[];$check=function($condition,$message)use(&$failures){if(!$condition)$failures[]=$message;};
$root=dirname(__DIR__);
$plugin=(string)file_get_contents($root.'/basketmania-camp-system.php');
$release=(string)file_get_contents($root.'/includes/class-bcs-release-11220.php');
$front=(string)file_get_contents($root.'/assets/css/front.css');
$qualification=(string)file_get_contents($root.'/assets/css/qualification.css');
$check(str_contains($plugin,'Version: 1.12.37')&&str_contains($plugin,"BCS_VERSION', '1.12.37'"),'Wersja 1.12.37 musi być spójna.');
$check(str_contains($release,"bcs-current-step-layout-11226")&&str_contains($release,"bcs-process-complete-11226"),'Panel Rodzica powinien przełączać się w tryb jednego kroku i zakończenia.');
$check(str_contains($release,":scope>section:not(.bcs-completed-documents-11224)")&&str_contains($release,"section.matches('.bcs-qualification-signing,.bcs-qualification-panel,.bcs-qualification-data-step-11221')"),'Po zakończeniu mają zostać tylko dokumenty, a wcześniej wyłącznie bieżący krok.');
$check(str_contains($front,'.bcs-parent-dashboard.bcs-current-step-layout-11226 .bcs-progress-card')&&str_contains($front,'.bcs-process-complete-11226 .bcs-status-card'),'Postęp etapów powinien być zawsze widoczny, a dodatkowy status kompaktowy.');
$check(str_contains($front,'.bcs-modal:not(.bcs-document-modal) .bcs-modal-dialog,.bcs-otp079-dialog')&&str_contains($front,'input[autocomplete="one-time-code"]'),'Okna OTP rodzica powinny mieć wspólny styl.');
$check(str_contains($qualification,'.bcs-otp079-dialog{')&&str_contains($qualification,'border-top:4px solid #f97316'),'Okna OTP organizatora powinny korzystać z tego samego stylu.');
if($failures){fwrite(STDERR,"Release 1.12.26 parent current step/OTP test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.26 parent current step/OTP checks passed.\n";
