<?php
if (!defined('ABSPATH')) exit;

/** 1.12.20 – automatyczna umowa, ponowne wystawienie i sekwencyjny proces po płatności. */
final class BCS_Release_11220 {
    private const SAVE_BILLING = 'bcs_parent_billing_11220';
    private const SAVE_QUALIFICATION_DATA = 'bcs_parent_qualification_data_11221';

    public static function init(): void {
        self::upgrade();
        remove_action('wp_ajax_bcs_withdraw_agreement_0190', [BCS_Release_0190_Hardening::class, 'withdraw_agreement'], 0);
        remove_action('wp_ajax_bcs_withdraw_agreement_0190', [BCS_Release_0190::class, 'ajax_withdraw_agreement']);
        add_action('wp_ajax_bcs_withdraw_agreement_0190', [self::class, 'withdraw_agreement'], -100);
        add_action('admin_post_'.self::SAVE_BILLING, [self::class, 'save_parent_billing']);
        add_action('admin_post_nopriv_'.self::SAVE_BILLING, [self::class, 'save_parent_billing']);
        add_action('admin_post_'.self::SAVE_QUALIFICATION_DATA, [self::class, 'save_qualification_data']);
        add_action('admin_post_nopriv_'.self::SAVE_QUALIFICATION_DATA, [self::class, 'save_qualification_data']);
        add_action('wp_footer', [self::class, 'parent_followup'], 50);
        add_action('wp_footer', [self::class, 'current_step_layout'], 54);
        add_action('wp_footer', [self::class, 'completed_documents'], 55);
        add_action('wp_footer', [self::class, 'portal_copy'], 60);
        add_action('admin_footer', [self::class, 'accepted_withdraw_button'], 2000);
    }

    private static function upgrade(): void {
        if((string)get_option('bcs_release_11220_db','')==='1.12.35')return;
        global $wpdb;$table=BCS_DB::table('registrations');
        $columns=[
            'special_educational_needs'=>'LONGTEXT NULL','medical_notes'=>'LONGTEXT NULL',
            'dietary_notes'=>'LONGTEXT NULL','vaccination_tetanus'=>'VARCHAR(20) NULL',
            'vaccination_diphtheria'=>'VARCHAR(20) NULL','vaccination_other'=>'TEXT NULL',
            'child_address'=>'TEXT NULL','billing_parent_confirmed_at'=>'DATETIME NULL',
        ];
        $ok=true;
        foreach($columns as $column=>$definition){
            if($wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s",$column))!==null)continue;
            if($wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}")===false){
                $ok=false;
                BCS_Utils::log('qualification_schema_repair_failed_11235',['column'=>$column,'db_error'=>(string)$wpdb->last_error]);
            }
        }
        if($ok)update_option('bcs_release_11220_db','1.12.35',false);
    }

    public static function billing_ready(int $id): bool {
        global $wpdb;
        return (bool)$wpdb->get_var($wpdb->prepare('SELECT billing_parent_confirmed_at FROM '.BCS_DB::table('registrations').' WHERE id=%d',$id));
    }

    /** Rozpoczyna sekwencję po pierwszym zaksięgowaniu pełnej wpłaty. */
    public static function start_post_payment(int $id): void {
        global $wpdb;
        $r=$wpdb->get_row($wpdb->prepare('SELECT billing_source,billing_parent_confirmed_at FROM '.BCS_DB::table('registrations').' WHERE id=%d',$id));
        if(!$r||!empty($r->billing_parent_confirmed_at)||(string)($r->billing_source??'')==='parent_after_payment')return;
        $wpdb->delete(BCS_DB::table('qualification_cards'),['registration_id'=>$id]);
        $wpdb->update(BCS_DB::table('registrations'),[
            'status'=>'billing_pending','billing_source'=>'','billing_initialized_at'=>null,
            'billing_parent_confirmed_at'=>null,'invoice_status'=>'not_generated','updated_at'=>BCS_Utils::now(),
        ],['id'=>$id]);
        BCS_Utils::log('post_payment_workflow_started_11230',['next_step'=>'billing'], $id);
    }

    public static function save_parent_billing(): void {
        $id=absint($_POST['registration_id']??0);$token=sanitize_text_field(wp_unslash($_POST['token']??''));
        check_admin_referer(self::SAVE_BILLING.'_'.$id);
        global $wpdb;$r=$wpdb->get_row($wpdb->prepare('SELECT r.*,c.name camp_name,c.start_date,c.end_date FROM '.BCS_DB::table('registrations').' r JOIN '.BCS_DB::table('camps').' c ON c.id=r.camp_id WHERE r.id=%d AND r.public_token=%s',$id,$token));
        if(!$r||$r->status==='cancelled'||$r->agreement_status!=='accepted'||(float)$r->paid_amount<(float)$r->total_amount) wp_die('Dane do faktury są dostępne po podpisaniu umowy i pełnej płatności.',403);
        $type=sanitize_key(wp_unslash($_POST['billing_type']??'individual'));if(!in_array($type,['individual','company'],true))$type='individual';
        $name=sanitize_text_field(wp_unslash($_POST['billing_name']??''));$street=sanitize_text_field(wp_unslash($_POST['billing_street']??''));$postal=sanitize_text_field(wp_unslash($_POST['billing_postal_code']??''));$city=sanitize_text_field(wp_unslash($_POST['billing_city']??''));$nip=preg_replace('/\D+/','',(string)($_POST['billing_nip']??''));
        if($name===''||$street===''||$postal===''||$city===''||($type==='company'&&strlen($nip)!==10)) wp_die('Uzupełnij komplet danych nabywcy. Dla firmy wymagany jest 10-cyfrowy NIP.',422);
        $default=trim((string)$r->child_first_name.' '.(string)$r->child_last_name.', '.(string)$r->camp_name.' ('.wp_date('d.m.Y',strtotime((string)$r->start_date)).'–'.wp_date('d.m.Y',strtotime((string)$r->end_date)).')');
        $notes=sanitize_textarea_field(wp_unslash($_POST['billing_ksef_description']??''));if($notes==='')$notes=$default;
        $now=BCS_Utils::now();$saved=$wpdb->update(BCS_DB::table('registrations'),['billing_type'=>$type,'billing_name'=>$name,'billing_street'=>$street,'billing_postal_code'=>$postal,'billing_city'=>$city,'billing_nip'=>$type==='company'?$nip:'','billing_notes'=>'','billing_ksef_description'=>$notes,'invoice_ksef_description'=>$notes,'billing_source'=>'parent_after_payment','billing_initialized_at'=>$now,'billing_updated_at'=>$now,'billing_parent_confirmed_at'=>null,'updated_at'=>$now],['id'=>$id]);
        if($saved===false)wp_die('Nie udało się zapisać danych do faktury. Spróbuj ponownie.',500);
        BCS_Utils::log('parent_billing_saved_11222',['type'=>$type,'default_description'=>$notes===$default],$id,null);
        $generated=BCS_KSeF_Invoice_Flow::generate_and_submit($id);$result=BCS_KSeF_Invoice_Flow::last_result();
        if(!$generated){$wpdb->update(BCS_DB::table('registrations'),['status'=>'billing_pending','billing_source'=>'parent_invoice_failed','updated_at'=>BCS_Utils::now()],['id'=>$id]);$message=(string)($result['message']??'Nie udało się wygenerować faktury w KSeF.');BCS_Utils::log('parent_invoice_ksef_failed_11222',['message'=>$message],$id,null);wp_safe_redirect(add_query_arg(['token'=>$token,'invoice_error'=>$message],get_permalink(get_page_by_path('panel-rodzica'))));exit;}
        $wpdb->update(BCS_DB::table('registrations'),['status'=>'qualification_data_pending','updated_at'=>BCS_Utils::now()],['id'=>$id]);
        BCS_Utils::log('parent_invoice_ksef_started_11222',['status'=>$result['status']??'','environment'=>$result['environment']??''], $id,null);
        wp_safe_redirect(add_query_arg(['token'=>$token,'qualification_data'=>1,'invoice_started'=>1],get_permalink(get_page_by_path('panel-rodzica'))));exit;
    }

    public static function save_qualification_data(): void {
        $id=absint($_POST['registration_id']??0);$token=sanitize_text_field(wp_unslash($_POST['token']??''));
        check_admin_referer(self::SAVE_QUALIFICATION_DATA.'_'.$id);
        global $wpdb;$r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.BCS_DB::table('registrations').' WHERE id=%d AND public_token=%s',$id,$token));
        if(!$r||$r->status==='cancelled'||$r->agreement_status!=='accepted'||(float)$r->total_amount<=0||(float)$r->paid_amount<(float)$r->total_amount||(string)($r->billing_source??'')!=='parent_after_payment'||empty($r->billing_initialized_at)||!empty($r->billing_parent_confirmed_at)) wp_die('Dane karty kwalifikacyjnej nie są obecnie dostępne. Najpierw potwierdź dane do faktury.',403);
        $fields=[];
        foreach(['special_educational_needs','medical_notes','dietary_notes','vaccination_other'] as $key)$fields[$key]=sanitize_textarea_field(wp_unslash($_POST[$key]??''));
        foreach(['vaccination_tetanus','vaccination_diphtheria'] as $key)$fields[$key]=sanitize_text_field(wp_unslash($_POST[$key]??''));
        foreach($fields as $value)if(trim($value)==='')wp_die('Uzupełnij wszystkie dane karty kwalifikacyjnej. Jeżeli dana informacja nie występuje, wpisz „brak”.',422);
        $fields['child_address']=BCS_Utils::registration_address($r);
        $fields['billing_parent_confirmed_at']=BCS_Utils::now();$fields['updated_at']=BCS_Utils::now();
        if($wpdb->update(BCS_DB::table('registrations'),$fields,['id'=>$id])===false){
            BCS_Utils::log('parent_qualification_data_save_failed_11235',['db_error'=>(string)$wpdb->last_error,'fields'=>array_keys($fields)],$id,null);
            wp_die('Nie udało się zapisać danych karty kwalifikacyjnej. Spróbuj ponownie. Jeżeli problem się powtórzy, skontaktuj się z organizatorem.',500);
        }
        BCS_Utils::log('parent_qualification_data_confirmed_11221',[], $id,null);
        $signing_url=BCS_Qualification::payment_received($id);
        if(!$signing_url){$wpdb->update(BCS_DB::table('registrations'),['billing_parent_confirmed_at'=>null,'updated_at'=>BCS_Utils::now()],['id'=>$id]);wp_die('Nie udało się przygotować karty kwalifikacyjnej. Spróbuj ponownie lub skontaktuj się z organizatorem.',500);}
        wp_safe_redirect($signing_url);exit;
    }

    public static function notify_full_payment(int $id): bool {
        $ctx=BCS_Communication_Engine::registration_context($id);if(!$ctx)return false;$r=$ctx['row'];$vars=$ctx['vars'];
        $subject=BCS_Template_Engine::render('Pełna płatność zaksięgowana – uzupełnij dane do faktury', $vars);
        $body=BCS_Template_Engine::render('<p>Dzień dobry {{PARENT_NAME}},</p><p>zaksięgowaliśmy pełną płatność za udział <strong>{{CHILD_NAME}}</strong> w turnusie <strong>{{CAMP_NAME}}</strong>.</p><p>Teraz główny rodzic zgłaszający uczestnika powinien sprawdzić dane do faktury. Po ich potwierdzeniu system wyśle fakturę do KSeF, przygotuje PDF, a następnie przeprowadzi przez uzupełnienie i podpisanie karty kwalifikacyjnej.</p><p><a href="{{PORTAL_URL}}" style="display:inline-block;background:#f97316;color:#fff;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:700">Uzupełnij dane do faktury</a></p><p>Ta wiadomość została wysłana wyłącznie do głównego rodzica/opiekuna wskazanego przy rejestracji.</p><p>Pozdrawiamy<br>Basketmania Camp</p>', $vars);
        $ok=BCS_Mailer::send((string)$r->parent_email,$subject,$body,['Content-Type: text/html; charset=UTF-8'],[],$id);
        BCS_Utils::log('full_payment_invoice_data_invitation_11222',['email_success'=>$ok,'recipient'=>'primary_parent'], $id,(int)($r->agreement_id??0));return $ok;
    }

    public static function parent_followup(): void {
        $token=sanitize_text_field(wp_unslash($_GET['token']??''));if($token==='')return;
        global $wpdb;$r=$wpdb->get_row($wpdb->prepare('SELECT r.*,c.name camp_name,c.start_date,c.end_date FROM '.BCS_DB::table('registrations').' r JOIN '.BCS_DB::table('camps').' c ON c.id=r.camp_id WHERE r.public_token=%s',$token));
        if(!$r||$r->agreement_status!=='accepted'||(float)$r->total_amount<=0||(float)$r->paid_amount<(float)$r->total_amount||!empty($r->billing_parent_confirmed_at))return;
        if((string)($r->billing_source??'')==='parent_after_payment'&&!empty($r->billing_initialized_at)){
            ob_start();?><section class="bcs-card bcs-highlight bcs-qualification-data-step-11221"><span class="bcs-section-kicker">Krok 2 po płatności</span><h2>Dane do karty kwalifikacyjnej</h2><p>Uzupełnij informacje wymagane do przygotowania karty. Po zapisaniu karta otworzy się od razu do zapoznania i podpisania kodem SMS. Jeżeli wskazano drugiego rodzica, jego osobny link zostanie wysłany dopiero po zapisaniu Twojego podpisu.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_QUALIFICATION_DATA);?>"><input type="hidden" name="registration_id" value="<?php echo (int)$r->id;?>"><input type="hidden" name="token" value="<?php echo esc_attr($token);?>"><?php wp_nonce_field(self::SAVE_QUALIFICATION_DATA.'_'.(int)$r->id);?><div class="bcs-grid"><label class="bcs-span">Specjalne potrzeby edukacyjne<textarea name="special_educational_needs" required><?php echo esc_textarea((string)($r->special_educational_needs??''));?></textarea><small>Wpisz „brak”, jeśli nie występują.</small></label><label class="bcs-span">Istotne informacje zdrowotne, rozwój psychofizyczny, alergie i leki<textarea name="medical_notes" required><?php echo esc_textarea((string)($r->medical_notes??''));?></textarea><small>Uwzględnij choroby przewlekłe, leki i dawki, okulary, aparat ortodontyczny oraz chorobę lokomocyjną. Wpisz „brak”, jeśli nie występują.</small></label><label class="bcs-span">Dieta, alergie i nietolerancje pokarmowe<textarea name="dietary_notes" required><?php echo esc_textarea((string)($r->dietary_notes??''));?></textarea><small>Wpisz „brak”, jeśli nie występują.</small></label><label>Szczepienie przeciw tężcowi – rok lub „brak”<input name="vaccination_tetanus" value="<?php echo esc_attr((string)($r->vaccination_tetanus??''));?>" required></label><label>Szczepienie przeciw błonicy – rok lub „brak”<input name="vaccination_diphtheria" value="<?php echo esc_attr((string)($r->vaccination_diphtheria??''));?>" required></label><label class="bcs-span">Inne szczepienia<textarea name="vaccination_other" required><?php echo esc_textarea((string)($r->vaccination_other??''));?></textarea><small>Wpisz „brak”, jeśli nie występują.</small></label></div><button class="bcs-button">Zapisz, otwórz i podpisz kartę</button></form></section><script>(function(){const s=document.querySelector('.bcs-qualification-data-step-11221'),q=document.querySelector('.bcs-qualification-signing,.bcs-qualification-panel');if(s&&q)q.before(s);else document.querySelector('.bcs-parent-grid main')?.append(s)})();</script><?php echo ob_get_clean();return;
        }
        $name=trim((string)($r->billing_name?:$r->parent_first_name.' '.$r->parent_last_name));$street=trim((string)($r->billing_street?:$r->parent_street.' '.$r->parent_house_number));$postal=(string)($r->billing_postal_code?:$r->parent_postal_code);$city=(string)($r->billing_city?:$r->parent_city);
        $individual=['billing_name'=>trim((string)$r->parent_first_name.' '.(string)$r->parent_last_name),'billing_street'=>trim((string)$r->parent_street.' '.(string)$r->parent_house_number),'billing_postal_code'=>(string)$r->parent_postal_code,'billing_city'=>(string)$r->parent_city,'billing_nip'=>'','billing_ksef_description'=>''];
        $default=trim($r->child_first_name.' '.$r->child_last_name.', '.$r->camp_name.' ('.wp_date('d.m.Y',strtotime($r->start_date)).'–'.wp_date('d.m.Y',strtotime($r->end_date)).')');$invoiceError=sanitize_text_field(wp_unslash($_GET['invoice_error']??''));
        ob_start();?><section class="bcs-card bcs-highlight bcs-billing-step-11220"><?php if($invoiceError!==''):?><div class="bcs-alert"><strong>Nie udało się utworzyć faktury.</strong><br><?php echo esc_html($invoiceError);?><br>Sprawdź konfigurację KSeF Organizatora lub spróbuj ponownie.</div><?php endif;?><span class="bcs-section-kicker">Krok po płatności</span><h2>Dane do faktury</h2><p>Sprawdź dane nabywcy. Po ich zapisaniu system utworzy fakturę, wyśle ją do KSeF i przygotuje PDF z numerem KSeF. Następnie przejdziesz bezpośrednio do karty kwalifikacyjnej. Jeżeli nie wpiszesz własnego opisu, KSeF otrzyma opis: <strong><?php echo esc_html($default);?></strong>. Domyślnie faktura jest wystawiana na głównego rodzica i jego adres z umowy.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>" data-individual="<?php echo esc_attr(wp_json_encode($individual));?>"><input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_BILLING);?>"><input type="hidden" name="registration_id" value="<?php echo (int)$r->id;?>"><input type="hidden" name="token" value="<?php echo esc_attr($token);?>"><?php wp_nonce_field(self::SAVE_BILLING.'_'.(int)$r->id);?><div class="bcs-grid"><label>Typ nabywcy<select name="billing_type"><option value="individual">Osoba prywatna</option><option value="company">Firma</option></select></label><label>Nazwa / imię i nazwisko<input name="billing_name" value="<?php echo esc_attr($name);?>" required></label><label>Ulica i numer<input name="billing_street" value="<?php echo esc_attr($street);?>" required></label><label>Kod pocztowy<input name="billing_postal_code" value="<?php echo esc_attr($postal);?>" required></label><label>Miejscowość<input name="billing_city" value="<?php echo esc_attr($city);?>" required></label><label>NIP firmy<input name="billing_nip" inputmode="numeric"></label><label class="bcs-span">Dodatkowy opis do KSeF<textarea name="billing_ksef_description" placeholder="<?php echo esc_attr($default);?>"></textarea></label></div><button class="bcs-button">Zapisz dane, wygeneruj fakturę i przejdź dalej</button></form></section><script>(function(){const s=document.querySelector('.bcs-billing-step-11220'),q=document.querySelector('.bcs-qualification-signing,.bcs-qualification-panel');if(s&&q)q.before(s);else document.querySelector('.bcs-parent-grid main')?.append(s);const form=s?.querySelector('form'),select=form?.elements.billing_type;if(!form||!select)return;const individual=JSON.parse(form.dataset.individual||'{}'),fields=['billing_name','billing_street','billing_postal_code','billing_city','billing_nip','billing_ksef_description'];let previous=select.value;select.addEventListener('change',()=>{if(select.value===previous)return;const values=select.value==='company'?{}:individual;fields.forEach(name=>{if(form.elements[name])form.elements[name].value=values[name]||''});previous=select.value})})();</script><?php echo ob_get_clean();
    }

    public static function completed_documents(): void {
        $token=sanitize_text_field(wp_unslash($_GET['token']??''));
        $qualificationId=absint($_GET['qualification']??0);
        if($token===''&&!$qualificationId)return;
        if($qualificationId){try{$context=BCS_Qualification::portal_context();if((int)$context['id']!==$qualificationId)return;}catch(Throwable $e){return;}}
        global $wpdb;
        $r=$qualificationId
            ?$wpdb->get_row($wpdb->prepare('SELECT r.id,r.public_token,r.agreement_status,(SELECT i.id FROM '.BCS_DB::table('invoices').' i WHERE i.registration_id=r.id ORDER BY i.id DESC LIMIT 1) invoice_id FROM '.BCS_DB::table('registrations').' r WHERE r.id=%d',$qualificationId))
            :$wpdb->get_row($wpdb->prepare('SELECT r.id,r.public_token,r.agreement_status,(SELECT i.id FROM '.BCS_DB::table('invoices').' i WHERE i.registration_id=r.id ORDER BY i.id DESC LIMIT 1) invoice_id FROM '.BCS_DB::table('registrations').' r WHERE r.public_token=%s',$token));
        if(!$r||$r->agreement_status!=='accepted')return;
        $card=BCS_Qualification::card((int)$r->id);
        if(!$card||!BCS_Qualification::invoice_signatures_complete((int)$r->id)||empty($r->invoice_id))return;
        $agreement=BCS_Document_Engine::download_url((int)$r->id,'agreement_signed');
        $qualification=BCS_Document_Engine::download_url((int)$r->id,'qualification');
        $invoice=BCS_Document_Engine::download_url((int)$r->id,'invoice');
        ob_start();?><section class="bcs-card bcs-completed-documents-11224"><span class="bcs-section-kicker">Proces zakończony</span><h2>Rejestracja zakończona pomyślnie</h2><p>Cały proces rejestracji na obóz przebiegł pomyślnie! Dziękujemy, że jesteś z nami i nie możemy się doczekać spotkania na tegorocznym Campie. Przed obozem otrzymacie Państwo komplet informacji organizacyjnych, który pomoże odpowiednio przygotować się na nasz obóz.</p><h3>Do pobrania</h3><div class="bcs-parent-actions"><a class="bcs-button bcs-secondary" href="<?php echo esc_url($agreement);?>">Podpisana umowa PDF</a><a class="bcs-button bcs-secondary" href="<?php echo esc_url($qualification);?>">Karta kwalifikacyjna PDF</a><a class="bcs-button bcs-secondary" href="<?php echo esc_url($invoice);?>">Faktura PDF</a></div></section><script>(function(){const section=document.querySelector('.bcs-completed-documents-11224'),main=document.querySelector('.bcs-parent-grid main'),dashboard=document.querySelector('.bcs-parent-dashboard');if(!section||!main)return;main.append(section);main.classList.add('bcs-process-complete-11226');dashboard?.classList.add('bcs-process-complete-11226');main.querySelectorAll(':scope>section:not(.bcs-completed-documents-11224)').forEach(item=>item.remove())})();</script><?php echo ob_get_clean();
    }

    public static function current_step_layout(): void {
        $token=sanitize_text_field(wp_unslash($_GET['token']??''));$qualificationId=absint($_GET['qualification']??0);if($token===''&&!$qualificationId)return;
        if($qualificationId){try{$context=BCS_Qualification::portal_context();if((int)$context['id']!==$qualificationId)return;}catch(Throwable $e){return;}}
        global $wpdb;$fields='id,status,agreement_status,paid_amount,total_amount,billing_source,billing_initialized_at,billing_parent_confirmed_at,(SELECT i.id FROM '.BCS_DB::table('invoices').' i WHERE i.registration_id=r.id ORDER BY i.id DESC LIMIT 1) invoice_id';
        $r=$qualificationId?$wpdb->get_row($wpdb->prepare('SELECT '.$fields.' FROM '.BCS_DB::table('registrations').' r WHERE id=%d',$qualificationId)):$wpdb->get_row($wpdb->prepare('SELECT '.$fields.' FROM '.BCS_DB::table('registrations').' r WHERE public_token=%s',$token));if(!$r)return;
        $agreementAccepted=$r->agreement_status==='accepted';$paid=$agreementAccepted&&(float)$r->total_amount>0&&(float)$r->paid_amount>=(float)$r->total_amount;$card=BCS_Qualification::card((int)$r->id);$cardSigned=$card&&BCS_Qualification::invoice_signatures_complete((int)$r->id);$complete=$paid&&$cardSigned&&!empty($r->invoice_id);
        $billingSubmitted=(string)($r->billing_source??'')==='parent_after_payment'&&!empty($r->billing_initialized_at);
        $step=!$agreementAccepted?'agreement':(!$paid?'payment':(!$billingSubmitted||empty($r->billing_parent_confirmed_at)?'billing':'qualification'));
        $refresh=$qualificationId&&$step==='qualification'&&!$complete&&in_array((string)$r->status,['card_parents','card_organizer'],true);
        $statusUrl=$refresh?BCS_Qualification::url($qualificationId,(string)$context['role'],(string)$context['token'],'status'):'';
        ?><script>(function(){const dashboard=document.querySelector('.bcs-parent-dashboard'),main=document.querySelector('.bcs-parent-grid main');if(!dashboard||!main)return;dashboard.classList.add('bcs-current-step-layout-11226');const complete=<?php echo $complete?'true':'false';?>,step=<?php echo wp_json_encode($step);?>;if(complete){dashboard.classList.add('bcs-process-complete-11226');main.classList.add('bcs-process-complete-11226');return}const matches=(section)=>{if(section.classList.contains('bcs-status-card'))return true;if(step==='billing')return section.classList.contains('bcs-billing-step-11220')||section.classList.contains('bcs-qualification-data-step-11221');if(step==='qualification')return section.matches('.bcs-qualification-signing,.bcs-qualification-panel,.bcs-qualification-data-step-11221');const heading=section.querySelector('h2')?.textContent.trim();return step==='agreement'?heading==='Umowa':heading==='Płatność'};main.querySelectorAll(':scope>section').forEach(section=>{if(!matches(section))section.remove()});<?php if($refresh):?>const statusUrl=<?php echo wp_json_encode($statusUrl);?>;const checkStatus=()=>fetch(statusUrl,{credentials:'same-origin',cache:'no-store',referrerPolicy:'no-referrer'}).then(response=>response.ok?response.json():null).then(result=>{if(result?.success&&result.data?.complete===true)window.location.reload()}).catch(()=>{});window.setInterval(checkStatus,12000);<?php endif;?>})();</script><?php
    }

    public static function portal_copy(): void {
        if(empty($_GET['token'])&&empty($_GET['qualification']))return; ?>
        <script>(function(){document.querySelectorAll('.bcs-camp-form .bcs-form-section').forEach((s,i)=>{const h=s.querySelector('h3');if(!h)return;if(i===0){h.textContent='Główny rodzic / opiekun prawny';if(!s.querySelector('.bcs-section-help'))h.insertAdjacentHTML('afterend','<p class="bcs-section-help">Dane tej osoby zostaną wpisane do umowy. Adres jest adresem strony umowy, a e-mail i telefon służą do przekazania dokumentu oraz podpisu SMS.</p>')}if(/Uczestnik obozu/i.test(h.textContent)&&!s.querySelector('.bcs-section-help'))h.insertAdjacentHTML('afterend','<p class="bcs-section-help">Tutaj podajesz dane identyfikacyjne uczestnika potrzebne do umowy. Dane zdrowotne i szczepienia uzupełnisz po płatności, w osobnym kroku karty kwalifikacyjnej.</p>');if(/Informacje dotyczące obozu/i.test(h.textContent)&&!s.querySelector('.bcs-section-help'))h.insertAdjacentHTML('afterend','<p class="bcs-section-help">Podaj osoby kontaktowe i upoważnione do odbioru oraz informacje, które organizator powinien znać podczas turnusu.</p>')});document.querySelectorAll('.bcs-readonly-card .bcs-form-preview-grid>div').forEach(d=>{const label=d.querySelector('span')?.textContent||'';if(/Alergie, leki|Dieta i żywienie|Adres uczestnika|Specjalne potrzeby|Szczepienie/i.test(label))d.remove()});document.querySelectorAll('.bcs-parent-dashboard p,.bcs-parent-dashboard span').forEach(e=>{e.childNodes.forEach(n=>{if(n.nodeType!==3)return;n.nodeValue=n.nodeValue.replace('po zaakceptowaniu Formularza Obozowego','po przesłaniu Formularza Obozowego').replace('PDF dostępny po akceptacji Organizatora','PDF dostępny po przesłaniu formularza')})})})();</script><?php
    }

    public static function withdraw_agreement(): void {
        if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Brak uprawnień.'],403);check_ajax_referer('bcs_withdraw_agreement_0190','nonce');$id=absint($_POST['registration_id']??0);global $wpdb;
        $r=$wpdb->get_row($wpdb->prepare('SELECT r.*,a.status agreement_real_status,(SELECT COUNT(*) FROM '.BCS_DB::table('invoices').' i WHERE i.registration_id=r.id) invoice_count FROM '.BCS_DB::table('registrations').' r LEFT JOIN '.BCS_DB::table('agreements').' a ON a.id=r.agreement_id WHERE r.id=%d',$id));
        if(!$r||$r->status==='cancelled')wp_send_json_error(['message'=>'Nie znaleziono aktywnego zgłoszenia.'],404);if((int)$r->invoice_count>0)wp_send_json_error(['message'=>'Nie można wycofać umowy po wystawieniu faktury.'],409);if(!in_array((string)$r->agreement_real_status,['pending','accepted'],true))wp_send_json_error(['message'=>'Brak wysłanej umowy do wycofania.'],409);
        $wpdb->delete(BCS_DB::table('otp'),['agreement_id'=>(int)$r->agreement_id]);$wpdb->delete(BCS_DB::table('qualification_cards'),['registration_id'=>$id]);
        $wpdb->update(BCS_DB::table('agreements'),['status'=>'draft','version'=>'draft','accepted_at'=>null,'accepted_ip'=>null,'accepted_user_agent'=>null,'accepted_phone_masked'=>null,'sms_message_id'=>null,'declaration_text'=>null],['id'=>(int)$r->agreement_id]);
        $wpdb->update(BCS_DB::table('registrations'),['agreement_status'=>'draft','status'=>'form_complete','form_verified_at'=>null,'form_verified_by'=>null,'agreement_sent_at'=>null,'agreement_sent_by'=>null,'billing_parent_confirmed_at'=>null,'invoice_status'=>'not_generated','updated_at'=>BCS_Utils::now()],['id'=>$id]);
        BCS_Utils::log('agreement_withdrawn_for_form_correction',['previous_status'=>$r->agreement_real_status,'requires_new_signature'=>true],$id,(int)$r->agreement_id);wp_send_json_success(['message'=>'Umowa została wycofana. Formularz Obozowy jest ponownie edytowalny. Po zapisaniu powstanie nowa umowa wymagająca nowego podpisu rodzica.']);
    }

    public static function accepted_withdraw_button(): void {
        if(!current_user_can('manage_options')||sanitize_key(wp_unslash($_GET['page']??''))!=='bcs-registrations'||empty($_GET['view']))return;$id=absint($_GET['view']);global $wpdb;$state=$wpdb->get_row($wpdb->prepare('SELECT agreement_status,(SELECT COUNT(*) FROM '.BCS_DB::table('invoices').' i WHERE i.registration_id=r.id) invoice_count FROM '.BCS_DB::table('registrations').' r WHERE r.id=%d',$id));if(!$state||!in_array((string)$state->agreement_status,['parent_signed','accepted'],true)||(int)$state->invoice_count>0)return;$nonce=wp_create_nonce('bcs_withdraw_agreement_0190'); ?>
        <script>(function(){const add=()=>{const q=document.querySelector('.bcs-quick-actions .bcs-crm-buttons,.bcs-quick-actions');if(!q||q.querySelector('.bcs-withdraw-accepted-11220'))return;const b=document.createElement('button');b.type='button';b.className='button bcs-withdraw-agreement-0191 bcs-withdraw-accepted-11220';b.innerHTML='<span class="dashicons dashicons-undo"></span> Cofnij umowę z podpisu i popraw formularz';b.onclick=async()=>{if(!confirm('Cofnąć umowę z podpisu? Podpis rodzica przestanie obowiązywać, formularz obozowy zostanie odblokowany, a nowa wersja umowy będzie wymagała ponownego podpisu.'))return;b.disabled=true;try{const r=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'bcs_withdraw_agreement_0190',nonce:<?php echo wp_json_encode($nonce);?>,registration_id:<?php echo wp_json_encode((string)$id);?>})});const j=await r.json();if(!j.success)throw new Error(j?.data?.message||'Nie udało się wycofać umowy.');alert(j.data.message);location.reload()}catch(e){alert(e.message);b.disabled=false}};q.append(b)};setTimeout(add,250);document.addEventListener('bcs:registration-card-refreshed',add)})();</script><?php
    }
}
