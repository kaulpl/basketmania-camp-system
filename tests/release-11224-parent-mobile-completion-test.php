<?php
$root=dirname(__DIR__);$failures=[];$check=function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=file_get_contents($root.'/basketmania-camp-system.php');
$release=file_get_contents($root.'/includes/class-bcs-release-11220.php');
$qualification=file_get_contents($root.'/includes/class-bcs-qualification.php');
$communications=file_get_contents($root.'/includes/class-bcs-communications.php');
$css=file_get_contents($root.'/assets/css/front.css');
$check(str_contains($plugin,'Version: 1.12.29')&&str_contains($plugin,"BCS_VERSION', '1.12.29'"),'Wersja 1.12.29 musi być spójna.');
$check(str_contains($release,"'current_step_layout'" )&&str_contains($release,"step==='agreement'?heading==='Umowa':heading==='Płatność'")&&str_contains($release,"bcs-process-complete-11226"),'Zakończone etapy umowy i płatności muszą znikać z głównej części panelu.');
$check(str_contains($release,"download_url((int)\$r->id,'invoice')")&&str_contains($release,'Podpisana umowa PDF')&&str_contains($release,'Karta kwalifikacyjna PDF')&&str_contains($release,'Faktura PDF'),'Box Do pobrania musi zawierać trzy dokumenty PDF.');
$check(str_contains($release,'Cały proces rejestracji na obóz przebiegł pomyślnie!')&&str_contains($release,'Do pobrania'),'Panel musi wyświetlać komunikat końcowy i box pobierania.');
$check(str_contains($communications,"'registration_completed' =>")&&str_contains($communications,'Proces rejestracji na {{CAMP_NAME}} zakończony pomyślnie'),'Wiadomość końcowa musi być edytowalnym szablonem.');
$check(str_contains($qualification,'add_option($notificationKey')&&str_contains($qualification,"send_to_registration(\$id,'registration_completed','email')")&&str_contains($qualification,'delete_option($notificationKey)'),'E-mail końcowy musi być wysyłany jednokrotnie, z ponowieniem po błędzie.');
$check(str_contains($css,'.bcs-parent-hero-modern h1{font-size:22px')&&str_contains($css,'.bcs-progress-card .bcs-steps{grid-template-columns:1fr')&&str_contains($css,'.bcs-parent-dashboard .bcs-button{width:100%'),'Panel mobilny musi mieścić się na telefonie i używać jednokolumnowego układu.');
if($failures){fwrite(STDERR,"Release 1.12.24 parent mobile completion test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.24 parent mobile completion checks passed.\n";
