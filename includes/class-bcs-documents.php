<?php
if (!defined('ABSPATH')) exit;

class BCS_Documents {
    public static function init(): void {
        add_action('admin_post_nopriv_bcs_download_document', [__CLASS__, 'download_document']);
        add_action('admin_post_bcs_download_document', [__CLASS__, 'download_document']);
        add_action('admin_post_nopriv_bcs_download_package', [__CLASS__, 'download_package']);
        add_action('template_redirect', [__CLASS__, 'public_download']);
        add_action('admin_post_bcs_download_package', [__CLASS__, 'download_package']);
    }

    public static function uploads_dir(): string {
        $u = wp_upload_dir();
        $dir = trailingslashit($u['basedir']).'basketmania-documents';
        if (!is_dir($dir)) wp_mkdir_p($dir);
        return $dir;
    }

    public static function clean_name(string $name): string {
        return sanitize_file_name(remove_accents($name));
    }

    public static function document_token(int $id, string $document): string {
        $document = sanitize_key($document);
        global $wpdb;
        $registration_token=(string)$wpdb->get_var($wpdb->prepare('SELECT public_token FROM '.BCS_DB::table('registrations').' WHERE id=%d',$id));
        return hash_hmac('sha256', $id.'|'.$registration_token.'|'.$document, wp_salt('auth'));
    }

    public static function download_url(int $id, string $document, string $token=''): string {
        $document = sanitize_key($document);
        if($token===''){
            global $wpdb;
            $token=(string)$wpdb->get_var($wpdb->prepare('SELECT public_token FROM '.BCS_DB::table('registrations').' WHERE id=%d',$id));
        }
        $args = [
            'bcs_document'=>1,
            'registration'=>$id,
            'document'=>$document,
            'token'=>self::document_token($id, $document),
            'access_token'=>$token,
        ];
        return add_query_arg($args, home_url('/'));
    }

    public static function public_download(): void {
        if (empty($_GET['bcs_document'])) return;
        self::download_document();
        exit;
    }

    private static function row(int $id): ?object {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT r.*,c.name camp_name,c.start_date,c.end_date,c.location,a.agreement_number,
                    o.name organizer_name,o.address organizer_address,o.nip organizer_nip,
                    a.html agreement_html,a.status agreement_status,a.accepted_at,
                    a.accepted_phone_masked,a.sms_message_id,a.document_hash
             FROM ".BCS_DB::table('registrations')." r
             JOIN ".BCS_DB::table('camps')." c ON c.id=r.camp_id
             LEFT JOIN ".BCS_DB::table('organizers')." o ON o.id=c.organizer_id
             LEFT JOIN ".BCS_DB::table('agreements')." a ON a.id=r.agreement_id
             WHERE r.id=%d",
            $id
        ));
    }

    private static function authorized(object $r, string $document, string $token): bool {
        $access=sanitize_text_field(wp_unslash($_GET['access_token']??''));
        if ($token === '' || $access==='' || empty($r->public_token)) return false;
        return hash_equals((string)$r->public_token,$access) && hash_equals(self::document_token((int)$r->id, $document), $token);
    }

    private static function dir(int $id): string {
        $dir = self::uploads_dir().'/registration-'.$id;
        if (!is_dir($dir)) wp_mkdir_p($dir);
        return $dir;
    }

    private static function pdf_or_error(string $html, string $path, string $title, bool $preserve_layout=false): string {
        if (!BCS_PDF::generate($html, $path, $title, $preserve_layout)) return '';
        return $path;
    }

    public static function form_pdf(int $id): string {
        $r = self::row($id);
        if (!$r) return '';
        $body = self::data_table($r);
        return self::pdf_or_error(
            self::html_document('Formularz zgłoszeniowy – zgłoszenie nr '.$id, $body),
            self::dir($id).'/'.$id.'_01-formularz-zgloszeniowy.pdf',
            'Formularz zgłoszeniowy – zgłoszenie nr '.$id
        );
    }

    public static function agreement_pdf(int $id, string $stage='current'): string {
        global $wpdb;
        if ($stage === 'signed' && class_exists('BCS_Release_050')) {
            BCS_Release_050::repair_registration($id, true);
        }

        $r = self::row($id);
        if (!$r || !$r->agreement_number) return '';

        $html = '';
        $label = 'Umowa';
        if (in_array($stage, ['draft','sent','signed'], true)) {
            $v = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM ".BCS_DB::table('agreement_versions')."
                 WHERE registration_id=%d AND stage=%s ORDER BY id DESC LIMIT 1",
                $id,
                $stage
            ));
            if ($v) {
                $html = (string)$v->html;
                $label = [
                    'draft'=>'Draft umowy',
                    'sent'=>'Umowa wysłana',
                    'signed'=>'Umowa podpisana',
                ][$stage];
            }
        }
        if ($html === '') $html = (string)$r->agreement_html;

        // Kompatybilność z rekordami sprzed 0.50. Nowe dokumenty mają sekcję
        // dowodową zapisaną w wersji signed i nie są tutaj uzupełniane drugi raz.
        if (
            $stage === 'signed'
            && $r->agreement_status === 'accepted'
            && !str_contains($html, 'Cyfrowe potwierdzenie podpisania umowy')
        ) {
            $vars = [
                '{{AGREEMENT_NUMBER}}'=>$r->agreement_number,
                '{{ACCEPTED_AT}}'=>$r->accepted_at,
                '{{PHONE_MASKED}}'=>$r->parent_phone,
                '{{SMS_ID}}'=>$r->sms_message_id,
                '{{DOCUMENT_HASH}}'=>$r->document_hash,
            ];
            $html .= BCS_Template_Engine::render(
                BCS_Template_Engine::get('documents', 'agreement_proof'),
                $vars
            );
        }

        $name = $stage === 'signed'
            ? $id.'-umowa-basketmaniacamp-podpisana.pdf'
            : $id.'_02-'.self::clean_name(strtolower(str_replace(' ', '-', $label))).'.pdf';
        return self::pdf_or_error(
            self::html_document($label.' '.$r->agreement_number.' – zgłoszenie nr '.$id, '<p class="small"><strong>Zgłoszenie nr '.$id.'</strong></p>'.$html),
            self::dir($id).'/'.$name,
            $label
        );
    }

    public static function qualification_pdf(int $id): string {
        if (!class_exists('BCS_Qualification')) return '';
        $html = BCS_Qualification::signed_document_html($id);
        if ($html === '') return '';
        return self::pdf_or_error(
            $html,
            self::dir($id).'/'.$id.'-karta-kwalifikacyjna-podpisana.pdf',
            'Karta kwalifikacyjna – zgłoszenie nr '.$id,
            true
        );
    }

    public static function regulations_pdf(int $id): string {
        $r = self::row($id);
        if (!$r) return '';
        $vars = [
            '{{CAMP_NAME}}'=>esc_html((string)$r->camp_name),
            '{{CAMP_DATES}}'=>esc_html(trim((string)$r->start_date.' – '.(string)$r->end_date)),
            '{{CAMP_LOCATION}}'=>esc_html((string)$r->location),
            '{{ORGANIZER_NAME}}'=>esc_html((string)$r->organizer_name),
            '{{ORGANIZER_ADDRESS}}'=>nl2br(esc_html((string)$r->organizer_address)),
            '{{ORGANIZER_NIP}}'=>esc_html((string)$r->organizer_nip),
        ];
        $html = BCS_Template_Engine::render(
            BCS_Template_Engine::get('documents', 'regulations'),
            $vars
        );
        return self::pdf_or_error(
            self::html_document('Regulamin obozu', $html),
            self::dir($id).'/03-regulamin-obozu.pdf',
            'Regulamin obozu'
        );
    }

    public static function invoice_path(int $id): string {
        global $wpdb;
        $invoice = $wpdb->get_row($wpdb->prepare(
            "SELECT file_path FROM ".BCS_DB::table('invoices')."
             WHERE registration_id=%d ORDER BY id DESC LIMIT 1",
            $id
        ));
        return ($invoice && !empty($invoice->file_path) && file_exists($invoice->file_path))
            ? (string)$invoice->file_path
            : '';
    }

    public static function complete_pdf(int $id): string {
        global $wpdb;
        if (class_exists('BCS_Release_050')) {
            BCS_Release_050::repair_registration($id, true);
        }

        $r = self::row($id);
        if (!$r) return '';
        $ready = (
            $r->form_status === 'complete'
            && !empty($r->form_verified_at)
            && $r->agreement_status === 'accepted'
            && (float)$r->total_amount > 0
            && (float)$r->paid_amount >= (float)$r->total_amount
        );
        if (!$ready) return '';

        $signed_html = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT html FROM ".BCS_DB::table('agreement_versions')."
             WHERE registration_id=%d AND stage='signed' ORDER BY id DESC LIMIT 1",
            $id
        ));
        if (trim($signed_html) === '') $signed_html = (string)$r->agreement_html;

        $following = '<div class="page-break" style="page-break-before:always"></div>'.self::data_table($r)
            .'<div class="page-break" style="page-break-before:always"></div>'.$signed_html;
        $body=BCS_Qualification::signed_document_html($id,$following);
        if ($body==='') return '';
        $year=preg_match('/^(\d{4})/',(string)$r->start_date,$match)?$match[1]:wp_date('Y');
        $filename=self::clean_name($id.'_'.$year.'_'.trim((string)$r->child_first_name).'_'.trim((string)$r->child_last_name).'.pdf');
        $path = self::dir($id).'/'.$filename;
        return self::pdf_or_error(
            $body,
            $path,
            'Komplet dokumentów',
            true
        );
    }

    private static function data_table(object $r): string {
        $invoice_address = trim(
            (string)($r->invoice_street ?? '')."\n"
            .trim((string)($r->invoice_postal_code ?? '').' '.(string)($r->invoice_city ?? ''))
        );
        $sole=!empty($r->sole_guardian);
        $second_phone=trim((string)($r->second_parent_phone ?? ''));
        $legacy_phone=trim((string)($r->parent_phone_alt ?? ''));
        $sections = [
            'Rodzic / opiekun prawny 1'=>[
                'Imię i nazwisko'=>trim((string)$r->parent_first_name.' '.(string)$r->parent_last_name),
                'E-mail'=>$r->parent_email,
                'Numer telefonu'=>$r->parent_phone,
                'Adres zamieszkania'=>BCS_Utils::registration_address($r),
            ],
            'Rodzic / opiekun prawny 2'=>$sole ? [
                'Oświadczenie'=>'Rodzic/opiekun prawny oświadczył, że sprawuje opiekę nad uczestnikiem obozu samodzielnie.',
            ] : [
                'Imię i nazwisko'=>trim((string)($r->second_parent_first_name ?? '').' '.(string)($r->second_parent_last_name ?? '')),
                'E-mail'=>$r->second_parent_email ?? '',
                'Numer telefonu'=>$second_phone,
            ],
            'Uczestnik obozu'=>[
                'Imię i nazwisko'=>trim((string)$r->child_first_name.' '.(string)$r->child_last_name),
                'Adres uczestnika'=>trim((string)($r->child_address ?? '')) ?: BCS_Utils::registration_address($r),
                'Data urodzenia'=>$r->child_birth_date,
                'PESEL'=>$r->child_pesel,
                'Wzrost'=>$r->child_height ? ((int)$r->child_height.' cm') : '',
                'Waga'=>!empty($r->child_weight) ? rtrim(rtrim(number_format((float)$r->child_weight,1,'.',''),'0'),'.').' kg' : '',
                'Rozmiar stroju'=>$r->shirt_size,
                'Klub'=>$r->child_club,
            ],
            'Zdrowie, żywienie i szczepienia'=>[
                'Specjalne potrzeby edukacyjne'=>$r->special_educational_needs ?? '',
                'Stan zdrowia, rozwój psychofizyczny i przyjmowane leki'=>$r->medical_notes,
                'Dieta, alergie i nietolerancje'=>$r->dietary_notes,
                'Szczepienie przeciw tężcowi – rok'=>$r->vaccination_tetanus ?? '',
                'Szczepienie przeciw błonicy – rok'=>$r->vaccination_diphtheria ?? '',
                'Inne szczepienia'=>$r->vaccination_other ?? '',
            ],
            'Informacje dotyczące pobytu'=>[
                'Kontakt podczas pobytu'=>$r->stay_contact,
                'Osoby upoważnione do odbioru'=>$r->authorized_pickup,
                'Dodatkowe informacje dla organizatora'=>$r->camp_notes,
            ],
            'Dane do faktury'=>[
                'Faktura'=>!empty($r->invoice_requested) ? 'tak' : 'nie',
                'Nabywca faktury'=>$r->invoice_buyer_name ?? '',
                'Adres do faktury'=>$invoice_address,
                'NIP nabywcy'=>$r->invoice_nip ?? '',
                'Dodatkowe dane na fakturze'=>$r->invoice_notes ?? '',
            ],
            'Turnus'=>[
                'Nazwa turnusu'=>$r->camp_name,
                'Termin'=>$r->start_date.' – '.$r->end_date,
                'Miejsce'=>$r->location,
            ],
        ];
        if ($legacy_phone!=='' && $legacy_phone!==$second_phone && $legacy_phone!==trim((string)$r->parent_phone)) {
            $sections['Rodzic / opiekun prawny 1']['Dodatkowy numer telefonu']=$legacy_phone;
        }
        $html='<section class="bcs-personal-form"><style>.bcs-personal-form{font-family:"DejaVu Sans",Arial,sans-serif;color:#172033}.bcs-personal-form>h1{margin:0 0 14px;padding:10px 12px;background:#172033;color:#fff;border-top:3px solid #f97316;font-size:17pt}.bcs-personal-form h2{margin:18px 0 7px;padding:7px 10px;background:#172033;color:#fff;border-top:2px solid #f97316;font-size:12pt}.bcs-personal-form table{width:100%;border-collapse:collapse;margin:0 0 12px;page-break-inside:auto}.bcs-personal-form tr{page-break-inside:avoid}.bcs-personal-form th,.bcs-personal-form td{border:1px solid #d9dee8;padding:7px 9px;vertical-align:top;font-size:9.5pt;line-height:1.35}.bcs-personal-form th{width:38%;background:#f3f5f8;color:#172033;font-weight:700}.bcs-personal-form td{background:#fff}</style><h1>Formularz obozowy</h1><p><strong>Zgłoszenie nr '.(int)$r->id.'</strong></p>';
        foreach($sections as $title=>$rows){$html.='<h2>'.esc_html($title).'</h2><table>';foreach($rows as $label=>$value){$value=trim((string)$value);$html.='<tr><th>'.esc_html($label).'</th><td>'.nl2br(esc_html($value!==''?$value:'—')).'</td></tr>';}$html.='</table>';}
        return $html.'</section>';
    }

    public static function build_package_attachments(int $id): array {
        return array_values(array_filter([
            self::form_pdf($id),
            self::agreement_pdf($id, 'signed'),
            BCS_Invoices::existing_path($id),
        ], 'file_exists'));
    }

    public static function generate_documents(int $id): array {
        return self::build_package_attachments($id);
    }

    public static function html_document(string $title, string $body): string {
        return '<!doctype html><html lang="pl"><head><meta charset="utf-8"><title>'.esc_html($title).'</title><style>'
            .'@page{margin:12mm}body{font-family:"DejaVu Sans",sans-serif;line-height:1.35;color:#111827;font-size:10px}'
            .'h1{color:#e85d04;font-size:22px}h2{color:#c2410c;font-size:16px;margin-top:20px}'
            .'table{border-collapse:collapse;width:100%;margin:10px 0}td,th{border:1px solid #d6d9df;padding:6px;text-align:left;vertical-align:top}'
            .'th{background:#fff7ed;color:#7c2d12}.small{font-size:8px;color:#667085}.page-break{page-break-before:always}'
            .'.proof{border:1px solid #f97316;padding:12px 14px;margin-top:20px}.proof h2{margin:0 0 6px}.proof p{margin:0;line-height:1.25}'
            .'.invoice-sheet{font-size:9px;color:#111}.invoice-head,.invoice-parties,.invoice-payment,.invoice-signatures{table-layout:fixed}'
            .'.invoice-head td,.invoice-parties td,.invoice-payment td,.invoice-signatures td{border:0}.invoice-logo{width:52%;vertical-align:middle}'
            .'.invoice-logo img{width:210px;height:auto}.invoice-meta{width:48%}.invoice-meta div{background:#ececec;border-bottom:2px solid #fff;text-align:center;padding:3px 8px}'
            .'.invoice-meta span{display:block;font-size:8px}.invoice-meta strong{font-size:10px}.invoice-parties{margin-top:28px}'
            .'.invoice-parties td{width:50%;padding:0 22px 0 0}.invoice-parties td+td{padding:0 0 0 22px}.invoice-bar{background:#e6e6e6;border-top:1px solid #111;text-align:center;font-weight:bold;padding:3px;margin-bottom:6px}'
            .'.invoice-title{text-align:center;color:#111;font-size:20px;margin:30px 0 14px}.invoice-items th,.invoice-items td{border:1px solid #222;padding:4px}'
            .'.invoice-items th{text-align:center;background:#ddd;color:#111;font-size:8px}.invoice-items td{text-align:center}.invoice-items td:nth-child(2){text-align:left}'
            .'.invoice-total td{font-weight:bold}.invoice-total td:first-child{text-align:right}.invoice-payment{margin-top:28px}.invoice-payment td{width:50%;padding:0 22px 0 0}'
            .'.invoice-payment td+td{padding:0 0 0 22px}.invoice-payment hr{border:0;border-top:1px solid #111;margin:6px 0}.invoice-note{border-top:1px solid #111;padding-top:7px;margin-top:22px}'
            .'.invoice-signatures{margin-top:32px}.invoice-signatures td{width:50%;padding:0 22px}.signature-space{height:62px;border:1px solid #111}.invoice-signatures small{display:block;text-align:center;margin-top:3px}'
            .'</style></head><body>'.$body.'</body></html>';
    }

    public static function download_document(): void {
        $id = absint($_GET['registration'] ?? 0);
        $type = sanitize_key(wp_unslash($_GET['document'] ?? ''));
        $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));
        $r = self::row($id);
        if (!$r || !self::authorized($r, $type, $token)) {
            BCS_Utils::log('document_download_denied', [
                'document'=>$type,
                'reason'=>$token === '' ? 'missing_token' : 'invalid_token',
                'ip'=>BCS_Utils::client_ip(),
            ], $id, null);
            wp_die('Nieprawidłowy dostęp.', 'Basketmania Camp', ['response'=>403]);
        }
        if ($type === 'form' && empty($r->form_verified_at) && !current_user_can('manage_options')) {
            wp_die(
                'Formularz PDF będzie dostępny po zaakceptowaniu go przez Organizatora.',
                'Basketmania Camp',
                ['response'=>403]
            );
        }

        $path = match ($type) {
            'form'=>self::form_pdf($id),
            'agreement_draft'=>self::agreement_pdf($id, 'draft'),
            'agreement_sent'=>self::agreement_pdf($id, 'sent'),
            'agreement_signed'=>self::agreement_pdf($id, 'signed'),
            'agreement_current'=>self::agreement_pdf($id, 'current'),
            'qualification'=>self::qualification_pdf($id),
            'invoice'=>self::invoice_path($id),
            'complete'=>self::complete_pdf($id),
            default=>'',
        };

        if ($type === 'invoice' && $path && file_exists($path) && !current_user_can('manage_options')) {
            global $wpdb;
            $invoice_id = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM ".BCS_DB::table('invoices')."
                 WHERE registration_id=%d ORDER BY id DESC LIMIT 1",
                $id
            ));
            if ($invoice_id) BCS_Invoices::record_parent_download($invoice_id, 'parent_portal_document');
        }
        if (!$path || !file_exists($path)) {
            wp_die(
                BCS_PDF::available()
                    ? 'Dokument nie jest jeszcze dostępny.'
                    : 'Dompdf nie jest zainstalowany. Zainstaluj zależności Composer w katalogu wtyczki.'
            );
        }
        BCS_Utils::log('document_downloaded', [
            'document'=>$type,
            'file'=>basename($path),
            'ip'=>BCS_Utils::client_ip(),
        ], $id, (int)$r->agreement_id);
        $downloadName=match($type){
            'agreement_signed'=>$id.'-umowa-basketmaniacamp-podpisana.pdf',
            'qualification'=>$id.'-karta-kwalifikacyjna-podpisana.pdf',
            'invoice'=>self::invoice_download_name($id,$path),
            default=>self::clean_name($id.'_'.$type.'_'.basename($path)),
        };
        self::stream($path,$downloadName);
    }

    private static function invoice_download_name(int $id,string $path): string {
        global $wpdb;
        $number=(string)$wpdb->get_var($wpdb->prepare(
            "SELECT invoice_number FROM ".BCS_DB::table('invoices')." WHERE registration_id=%d ORDER BY id DESC LIMIT 1",
            $id
        ));
        return $number!==''?self::clean_name(str_replace('/','-',$number).'.pdf'):basename($path);
    }

    private static function stream(string $path,string $filename=''): void {
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="'.($filename!==''?$filename:basename($path)).'"');
        header('Content-Length: '.filesize($path));
        readfile($path);
        exit;
    }

    public static function package_path(int $id): string {
        return self::complete_pdf($id);
    }

    public static function download_package(): void {
        $_GET['document'] = 'complete';
        self::download_document();
    }
}
