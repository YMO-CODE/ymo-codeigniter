<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Embedded CRM defaults (secrets via getenv in production).
 */
$config['crm_webhook_hmac_secret'] = getenv('CRM_WEBHOOK_SECRET') ?: '';
$config['crm_meta_verify_token']  = getenv('CRM_META_VERIFY_TOKEN') ?: '';
$config['crm_meta_access_token']  = getenv('CRM_META_ACCESS_TOKEN') ?: '';
$config['crm_whatsapp_phone_number_id'] = getenv('CRM_WHATSAPP_PHONE_NUMBER_ID') ?: '';
$config['crm_meta_page_id']       = getenv('CRM_META_PAGE_ID') ?: '';
$config['crm_campaign_batch_size'] = 35;
// Pause between WhatsApp campaign messages (ms). 200 = about 5 a second.
$config['crm_wa_send_gap_ms'] = 200;
$config['crm_task_reminder_hours'] = 48;
$config['crm_customer_active_months'] = 12;
$config['crm_service_due_months'] = 6;
$config['crm_resume_max_kb']       = 4096;
$config['crm_resume_allowed_types']= 'pdf|doc|docx';
$config['crm_resume_upload_path']  = FCPATH.'uploads/crm/resumes/';
$config['crm_sms_campaign_tpl']    = getenv('YMO_TPL_CRM_CAMPAIGN') ?: '';

/*
 * WhatsApp Cloud API (CRM v5). Nothing is sent unless the access token and
 * phone number id above are set. Booking/customer notifications only switch
 * from SMS to WhatsApp when CRM_WHATSAPP_NOTIFY=1 (SMS stays the fallback).
 */
$config['crm_meta_graph_version']      = getenv('CRM_META_GRAPH_VERSION') ?: 'v19.0';
// Graph API host; only changed for local testing against a mock.
$config['crm_meta_graph_base']         = getenv('CRM_META_GRAPH_BASE') ?: 'https://graph.facebook.com';
// System-user token for WhatsApp (falls back to CRM_META_ACCESS_TOKEN when empty).
$config['crm_whatsapp_access_token']   = getenv('CRM_WHATSAPP_ACCESS_TOKEN') ?: '';
$config['crm_whatsapp_waba_id']        = getenv('CRM_WHATSAPP_WABA_ID') ?: '';
// Meta business portfolio that owns the WhatsApp account (for the Billing link on Today).
$config['crm_meta_business_id']        = getenv('CRM_META_BUSINESS_ID') ?: '3506576792820788';
$config['crm_meta_app_secret']         = getenv('CRM_META_APP_SECRET') ?: '';
$config['crm_whatsapp_notify_enabled'] = getenv('CRM_WHATSAPP_NOTIFY') === '1';
$config['crm_whatsapp_media_path']     = FCPATH.'../storage/whatsapp/';
$config['crm_whatsapp_media_max_kb']   = 5120;
$config['crm_whatsapp_opt_out_words']  = array('stop', 'unsubscribe', 'stop all', 'opt out', 'optout', 'stop promotions');

/*
 * Customer notification event => approved WhatsApp template.
 * `params` lists the variables in {{1}}, {{2}}… order (same names the SMS
 * templates use). `header` = 'document' / 'image' when the template has a
 * media header. Template names/languages are env-overridable so they can
 * match whatever gets approved in WhatsApp Manager. An event with an empty
 * name simply uses SMS.
 */
$config['crm_whatsapp_templates'] = array(
    'booking_confirmed' => array(
        'name'   => getenv('YMO_WA_TPL_BOOKING_CONFIRMED') ?: 'booking_confirmed',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('name', 'ref', 'package'),
    ),
    'booking_status' => array(
        'name'   => getenv('YMO_WA_TPL_BOOKING_STATUS') ?: 'booking_status',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('ref', 'status'),
    ),
    'service_reminder' => array(
        'name'   => getenv('YMO_WA_TPL_SERVICE_REMINDER') ?: 'service_reminder',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('name', 'vehicle'),
    ),
    // Google review ask with a "Write a Google review" link button
    // (https://www.yourmechaniconline.com/review/<workshop>).
    // service_feedback is the Utility version; review_request_google (Marketing) is the
    // fallback while it is in review or if Meta rejects it.
    'review_request' => array(
        'name'       => getenv('YMO_WA_TPL_REVIEW_REQUEST') ?: 'service_feedback',
        'lang'       => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'     => array('name', 'workshop_label'),
        'url_button' => 'workshop',
        'fallback'   => 'review_request_marketing',
    ),
    'review_request_marketing' => array(
        'name'       => getenv('YMO_WA_TPL_REVIEW_REQUEST_MKT') ?: 'review_request_google',
        'lang'       => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'     => array('name', 'workshop_label'),
        'url_button' => 'workshop',
    ),
    'invoice_sent' => array(
        'name'   => getenv('YMO_WA_TPL_INVOICE_SENT') ?: 'invoice_sent',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('ref', 'total'),
        'header' => 'document',
    ),
    // Used for booking photo/estimate updates when the customer has not
    // messaged in the last 24h (outside the free-form window).
    'service_update' => array(
        'name'   => getenv('YMO_WA_TPL_SERVICE_UPDATE') ?: 'service_update',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('ref', 'msg'),
        'header' => 'image',
    ),
    // Utility replacements for service_update (a Marketing template: Meta drops those with
    // error 131049 for many Indian numbers). If the new template is missing, not approved
    // yet, or the send fails, Customer_notifier retries with `fallback`.
    'inspection_report' => array(
        'name'       => getenv('YMO_WA_TPL_INSPECTION_REPORT') ?: 'inspection_report',
        'lang'       => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'     => array('ref', 'summary'),
        'url_button' => 'token', // https://www.yourmechaniconline.com/check/{{1}}
        'fallback'   => 'service_update',
    ),
    'job_update' => array(
        'name'     => getenv('YMO_WA_TPL_JOB_UPDATE') ?: 'job_update',
        'lang'     => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'   => array('ref', 'msg'),
        'header'   => 'image',
        'fallback' => 'service_update',
    ),
    // Job card invoice with a "Pay now" link to the UPI pay page (falls back to invoice_sent).
    'invoice_pay' => array(
        'name'       => getenv('YMO_WA_TPL_INVOICE_PAY') ?: 'invoice_pay',
        'lang'       => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'     => array('ref', 'vehicle', 'amount'),
        'header'     => 'document',
        'url_button' => 'pay_token',
    ),
    // Payment due reminder from Money → Invoices (falls back to resending the invoice).
    'payment_reminder' => array(
        'name'       => getenv('YMO_WA_TPL_PAYMENT_REMINDER') ?: 'payment_reminder',
        'lang'       => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params'     => array('ref', 'vehicle', 'amount'),
        'url_button' => 'pay_token',
    ),
    // Estimate / quotation PDF from the booking page outside the 24h window.
    'estimate_sent' => array(
        'name'   => getenv('YMO_WA_TPL_ESTIMATE_SENT') ?: 'estimate_sent',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('ref', 'msg'),
        'header' => 'document',
    ),
    // Work order (job card) PDF from the work order screen.
    'work_order_sent' => array(
        'name'   => getenv('YMO_WA_TPL_WORK_ORDER_SENT') ?: 'work_order_sent',
        'lang'   => getenv('YMO_WA_TPL_LANG') ?: 'en',
        'params' => array('ref', 'msg'),
        'header' => 'document',
    ),
);
