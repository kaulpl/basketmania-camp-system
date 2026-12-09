<?php
$root=dirname(__DIR__);$failures=[];$check=function(bool $ok,string $message)use(&$failures){if(!$ok)$failures[]=$message;};
$plugin=(string)file_get_contents($root.'/basketmania-camp-system.php');
$frontend=(string)file_get_contents($root.'/includes/class-bcs-frontend.php');
$admin=(string)file_get_contents($root.'/includes/class-bcs-admin.php');
$release187=(string)file_get_contents($root.'/includes/class-bcs-release-0187.php');
$marketing=(string)file_get_contents($root.'/includes/class-bcs-release-096.php');
$check(str_contains($plugin,'Version: 1.12.37')&&str_contains($plugin,"BCS_VERSION', '1.12.37'"),'Wersja 1.12.37 musi być spójna.');
$check(str_contains($frontend,"add_shortcode('FORMULARZ-ZAPISY-CAMP', [__CLASS__, 'embedded_signup_shortcode'])"),'Brakuje publicznego tagu [FORMULARZ-ZAPISY-CAMP].');
$check(str_contains($frontend,"add_shortcode('formularz-zapisy-camp', [__CLASS__, 'embedded_signup_shortcode'])"),'Shortcode powinien działać także po normalizacji wielkości liter przez edytor.');
$check(str_contains($frontend,"return do_shortcode('[basketmania_signup]');"),'Nowy tag powinien korzystać z istniejącej, kompletnej ścieżki zapisów.');
$check(str_contains($frontend,"wp_safe_redirect(add_query_arg('edit','camp',self::portal_url(\$token)))")||str_contains($marketing,"wp_safe_redirect(add_query_arg('edit', 'camp', self::portal_url(\$token)))"),'Po wstępnym zgłoszeniu rodzic musi trafić do pełnego Formularza Obozowego.');
$check(str_contains($release187,"add_shortcode('basketmania_signup', [self::class, 'signup_shortcode'])")&&str_contains($marketing,'inject_marketing_consent'),'Alias powinien zachować aktualne reguły zapisów oraz zgodę marketingową.');
$check(str_contains($admin,'[FORMULARZ-ZAPISY-CAMP]')&&str_contains($admin,'Formularz wstępnych zapisów'),'Tag musi być widoczny i opisany w Ustawieniach.');
if($failures){fwrite(STDERR,"Release 1.12.37 embeddable signup shortcode test FAILED:\n- ".implode("\n- ",$failures)."\n");exit(1);}echo "Release 1.12.37 embeddable signup shortcode checks passed.\n";
