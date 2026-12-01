<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Home extends MY_Controller
{
    public function index()
    {
        $this->load->model('package_model');
        $packages = $this->package_model->list_active_with_features();
        // Cheapest first: the entry package is what ads and the main site quote.
        usort($packages, function ($a, $b) {
            return ((float) $a['price'] <=> (float) $b['price']) ?: ((int) $a['id'] <=> (int) $b['id']);
        });

        $biz_file = APPPATH.'config/marketing_business.php';
        $biz = is_file($biz_file) ? (require $biz_file) : array();
        $trust = function_exists('marketing_trust_config') ? marketing_trust_config() : array();

        $reviews = array();
        $rev_file = APPPATH.'config/marketing_reviews.php';
        if (is_file($rev_file)) {
            $all = require $rev_file;
            if (is_array($all)) {
                $reviews = array_slice(array_values(array_filter($all, function ($r) {
                    return (int) ($r['rating'] ?? 0) >= 5 && trim((string) ($r['text'] ?? '')) !== '';
                })), 0, 3);
            }
        }

        $last_booking = NULL;
        if (!empty($this->user['id'])) {
            $this->load->model('booking_model');
            $rows = $this->booking_model->for_user((int) $this->user['id'], 1);
            $last_booking = $rows ? $rows[0] : NULL;
        }

        $wa_msg = 'Hi YMO, I would like to book a car service';
        $wa_url = function_exists('marketing_business_whatsapp_url')
            ? marketing_business_whatsapp_url($wa_msg)
            : 'https://wa.me/'.preg_replace('/\D/', '', (string) ($biz['whatsapp_e164'] ?? '917744065904')).'?text='.rawurlencode($wa_msg);

        $this->render('home/index', array(
            'title'        => 'Book your car service',
            'packages'     => $packages,
            'reviews'      => $reviews,
            'rating'       => (float) ($trust['google_rating'] ?? 4.8),
            'review_count' => (int) ($trust['review_count'] ?? 0),
            'warranty'     => (string) ($biz['warranty_badge'] ?? ''),
            'cities'       => (array) $this->config->item('ymo_service_cities'),
            'last_booking' => $last_booking,
            'wa_url'       => $wa_url,
        ));
    }
}
