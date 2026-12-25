<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Your Mechanic Online — application configuration
|--------------------------------------------------------------------------
|
| All application-specific knobs live here. Real secrets are read from
| environment variables (see .env.example) so they never land in version
| control. Defaults below are safe stand-ins for local development.
|
*/

// --- Branding / contact -----------------------------------------------------
$config['ymo_brand_name']     = 'Your Mechanic Online';
$config['ymo_google_ads_tag_id'] = 'AW-767713505';
// Google Ads conversion actions (send_to values from Google Ads > Goals > Conversions).
$config['ymo_google_ads_conversions'] = array(
    'quick_book' => 'AW-767713505/4F4bCLbgyrodEOHBie4C', // Website - Quick book submitted
    'booking'    => 'AW-767713505/KL3fCLngyrodEOHBie4C', // Website - Online booking completed
    'phone'      => 'AW-767713505/qHiICJqay7odEOHBie4C', // Website - Phone number tap
    'whatsapp'   => 'AW-767713505/grINCJ2ay7odEOHBie4C', // Website - WhatsApp tap
    // Sent instead of the four above on luxury pages (and the rest of that visit). Not an account goal:
    // only the luxury campaign optimises for it.
    'luxury_lead' => 'AW-767713505/DqAOCJ7LqNQdEOHBie4C', // Website - Luxury lead (Request quote)
);
$config['ymo_brand_short']    = 'YMO';
$__ymo_biz = is_file(__DIR__.'/marketing_business.php') ? require __DIR__.'/marketing_business.php' : array();
$config['ymo_support_phone']  = !empty($__ymo_biz['phone_display']) ? $__ymo_biz['phone_display'] : '+91 75587 83868';
// Every work order / invoice sent to a customer on WhatsApp is also sent (same template + PDF) to this
// office number. Empty = no copy. Override with YMO_DOC_COPY_WHATSAPP.
$config['crm_doc_copy_whatsapp'] = getenv('YMO_DOC_COPY_WHATSAPP') !== FALSE ? trim((string) getenv('YMO_DOC_COPY_WHATSAPP')) : '+917558713868';
$config['ymo_support_email']  = getenv('YMO_SUPPORT_EMAIL') ?: 'contactus@yourmechaniconline.com';
$config['ymo_admin_notify']   = getenv('YMO_ADMIN_NOTIFY')  ?: 'admin@yourmechaniconline.com';
$config['ymo_marketing_url']  = (($__m = getenv('YMO_MARKETING_APP_URL')) !== FALSE && trim((string) $__m) !== '')
    ? rtrim((string) $__m, '/')
    : 'https://www.yourmechaniconline.com';
$config['ymo_app_url']        = getenv('YMO_APP_URL') ?: 'https://booking.yourmechaniconline.com';

// LiveChat widget (customer-facing pages). Set YMO_LIVECHAT_LICENSE=0 to disable.
$config['livechat_license']   = (int) (getenv('YMO_LIVECHAT_LICENSE') !== FALSE && getenv('YMO_LIVECHAT_LICENSE') !== ''
    ? getenv('YMO_LIVECHAT_LICENSE')
    : 19881722);

// YMOChat: our own website chat + live visitors in the CRM (replaces LiveChat).
// On by default; set YMO_YMOCHAT=0 to switch it off (LiveChat comes back if licensed).
$config['ymochat_enabled'] = (getenv('YMO_YMOCHAT') === FALSE || trim((string) getenv('YMO_YMOCHAT')) !== '0');
if ($config['ymochat_enabled']) {
    $config['livechat_license'] = 0;
}
// Name visitors see on team replies in YMOChat ("Shreya from YMO"), whoever answers.
$config['ymochat_agent_name'] = trim((string) getenv('YMO_YMOCHAT_AGENT')) ?: 'Shreya';
// Late-night hours (IST, 24h clock): the chat says we're not available and asks
// for name, mobile, city and car so a lead is waiting for the morning team.
$config['ymochat_offline_from'] = 23;
$config['ymochat_offline_until'] = 9;
// The midnight CRM summary goes to this one inbox only (everyone's follow-ups in one email).
$config['crm_digest_to'] = trim((string) getenv('YMO_CRM_DIGEST_TO')) ?: 'contactus@yourmechaniconline.com';
// Greeting sent automatically when someone arrives on the website (once per visit, 9 AM-8 PM,
// not again if the team or this greeting wrote to them in the last 12 hours). Shown as "YMO".
$config['ymochat_auto_greet'] = (getenv('YMO_YMOCHAT_GREET') === FALSE || trim((string) getenv('YMO_YMOCHAT_GREET')) !== '0');
$config['ymochat_auto_greet_text'] = 'Hi! 👋 This is YMO. Need your car serviced? We can pick it up from your home or office at the earliest available slot. 🚗 Reply here and someone from our team will answer.';

// Cities where service is currently offered. Used to populate the signup
// dropdown and to validate the chosen city. Add a new row here when expanding.
$config['ymo_service_cities'] = array('Indore', 'Pune', 'Nashik');

// --- OTP --------------------------------------------------------------------
$config['otp_length']            = 6;
$config['otp_ttl_seconds']       = 600;     // 10 minutes
$config['otp_resend_cooldown']   = 30;      // seconds between resend
$config['otp_max_attempts']      = 5;       // per code
$config['otp_ip_hourly_limit']   = 20;      // per IP per hour
$config['otp_mobile_hourly_limit'] = 5;     // per mobile per hour
// WhatsApp backup for OTPs: approved AUTHENTICATION template with a copy-code button.
// Set YMO_WA_TPL_OTP= (empty) in .env to switch the WhatsApp step off.
$config['otp_whatsapp_template'] = getenv('YMO_WA_TPL_OTP') !== FALSE ? getenv('YMO_WA_TPL_OTP') : 'ymo_login_code';
$config['otp_whatsapp_lang']     = getenv('YMO_WA_TPL_OTP_LANG') ?: 'en';

// In non-production environments, skip OTP entirely and auto-mark the
// mobile as verified at signup time. Also makes the magic code '000000'
// pass `Otp_service::verify()` in case some flow still hits the verify step.
// Hard-disabled in production no matter what.
$config['dev_auto_verify_otp'] = (ENVIRONMENT !== 'production');

// --- Auth -------------------------------------------------------------------
$config['auth_login_attempts']    = 5;      // before lockout
$config['auth_lockout_minutes']   = 15;
$config['auth_password_min']      = 8;

// --- Reminders --------------------------------------------------------------
// Default service reminder window in months (proposal mentions 4 or 8)
$config['reminder_months']        = 4;
$config['reminder_review_days']   = 3;      // review prompt earliest = N days after completion
$config['cron_chunk_size']        = 200;

// --- SMS gateway (MSG91) ----------------------------------------------------
$config['sms_driver']             = getenv('YMO_SMS_DRIVER') ?: 'msg91';
$config['sms_msg91_authkey']      = getenv('YMO_MSG91_AUTHKEY') ?: '';
$config['sms_msg91_sender']       = getenv('YMO_MSG91_SENDER')  ?: 'YMOCAR';
$config['sms_msg91_route']        = getenv('YMO_MSG91_ROUTE')   ?: '4'; // transactional
$config['sms_msg91_country']      = '91';

// DLT-registered template IDs (must be filled in production)
$config['sms_templates'] = array(
	'otp'                => getenv('YMO_TPL_OTP')             ?: '',
	'booking_confirmed'  => getenv('YMO_TPL_BOOKING_OK')      ?: '',
	'booking_status'     => getenv('YMO_TPL_BOOKING_STATUS')  ?: '',
	'service_reminder'   => getenv('YMO_TPL_SERVICE_REMIND')  ?: '',
	'review_request'     => getenv('YMO_TPL_REVIEW')          ?: '',
	'invoice_sent'       => getenv('YMO_TPL_INVOICE')         ?: '',
	'crm_campaign'       => getenv('YMO_TPL_CRM_CAMPAIGN')    ?: '',
	'referral_credit'    => getenv('YMO_TPL_REFERRAL')        ?: '',
);

// MSG91 API variable names — must match ##name## placeholders in each MSG91 template.
// Defaults: otp → otp; all others → var1, var2, … Override per template via env:
//   YMO_MSG91_VARKEYS_BOOKING_STATUS=var1,var2
$config['sms_msg91_var_keys'] = array(
	'otp'               => ($__v = getenv('YMO_MSG91_VARKEYS_OTP')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('otp'),
	'booking_confirmed' => ($__v = getenv('YMO_MSG91_VARKEYS_BOOKING_CONFIRMED')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('var1', 'var2'),
	'booking_status'    => ($__v = getenv('YMO_MSG91_VARKEYS_BOOKING_STATUS')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('var1', 'var2'),
	'service_reminder'  => ($__v = getenv('YMO_MSG91_VARKEYS_SERVICE_REMINDER')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('var1', 'var2'),
	'review_request'    => ($__v = getenv('YMO_MSG91_VARKEYS_REVIEW_REQUEST')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('var1', 'var2'),
	'invoice_sent'      => ($__v = getenv('YMO_MSG91_VARKEYS_INVOICE_SENT')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('alp', 'num'), // MSG91: ##alp## (booking) then ##num## (total)
	'referral_credit'   => ($__v = getenv('YMO_MSG91_VARKEYS_REFERRAL_CREDIT')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('num', 'alp'), // MSG91: ##num## (amount) then ##alp## (booking)
	'crm_campaign'      => ($__v = getenv('YMO_MSG91_VARKEYS_CRM_CAMPAIGN')) && $__v !== '' ? array_map('trim', explode(',', $__v)) : array('alp', 'name'), // MSG91 v1 template has one slot ##alp##; for _V2 set env to msg,name
);

// --- Referral programme -----------------------------------------------------
$config['referral_enabled']         = getenv('YMO_REFERRAL_ENABLED') !== '0';
$config['referral_credit_referrer'] = (float) (getenv('YMO_REFERRAL_CREDIT_REFERRER') ?: 500);
$config['referral_credit_referred'] = (float) (getenv('YMO_REFERRAL_CREDIT_REFERRED') ?: 300);

// --- Email (SMTP via PHPMailer) --------------------------------------------
$config['mail_host']      = getenv('YMO_MAIL_HOST')     ?: 'smtp.gmail.com';
$config['mail_port']      = (int) (getenv('YMO_MAIL_PORT') ?: 587);
$config['mail_username']  = getenv('YMO_MAIL_USER')     ?: '';
$config['mail_password']  = getenv('YMO_MAIL_PASS')     ?: '';
$config['mail_encryption']= getenv('YMO_MAIL_ENC')      ?: 'tls';   // tls|ssl
$config['mail_from_email']= getenv('YMO_MAIL_FROM')     ?: 'no-reply@yourmechaniconline.com';
$config['mail_from_name'] = getenv('YMO_MAIL_FROM_NAME')?: 'Your Mechanic Online';

// --- File uploads -----------------------------------------------------------
$config['upload_max_kb']        = 3072;        // 3 MB
$config['upload_image_max_w']   = 1280;
$config['upload_allowed_types'] = 'jpg|jpeg|png|webp';
$config['upload_vehicle_path']  = FCPATH.'uploads/vehicles/';
$config['upload_vehicle_url']   = 'uploads/vehicles/';
$config['offer_upload_path']    = FCPATH.'uploads/offers/';

// CORS origins allowed to fetch GET /api/offers/active from the browser.
$config['offer_cors_origins'] = array(
    'https://yourmechaniconline.com',
    'https://www.yourmechaniconline.com',
);

// --- Misc -------------------------------------------------------------------
$config['booking_per_page']     = 15;
$config['admin_per_page']       = 25;
