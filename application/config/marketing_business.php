<?php

defined('BASEPATH') OR exit('No direct script access allowed');



/**

 * Single source of truth for NAP, warranty copy, and per-city GBP/geo.

 */

return array(

    'brand_name'       => 'Your Mechanic Online',

    'brand_short'      => 'YMO',

    'legal_entity'     => 'YMO Mobility Solutions Private Limited',

    'phone_display'    => '+91 75587 83868',

    'phone_e164'       => '+917558783868',

    'phone_schema'     => '+91-7558783868',

    'email'            => 'contactus@yourmechaniconline.com',

    // WhatsApp Business (Cloud API) number: chats land in the CRM inbox with phone alerts.
    // Calls stay on phone_e164 above.
    'whatsapp_e164'    => '917744065904',
    'whatsapp_display' => '+91 77440 65904',

    'parts_policy'     => 'We use OEM, OES, or brand-approved parts matched to your car and the job — alternatives are explained on your estimate before anything is fitted. Customer-supplied parts can be fitted on request where safe and appropriate.',

    'payment_policy'   => 'For most bookings you pay when your car is delivered after the job is complete. If special-order parts or large repairs are needed, we may ask for an advance against the approved quote — UPI, card, and cash are accepted.',

    // Standing offer shown in a strip at the top of every public page (hidden on luxury pages).
    // Set 'show' to FALSE to turn it off everywhere.
    'standing_offer'   => array(
        'show'     => TRUE,
        'label'    => 'Offer',
        'text'     => 'FREE wheel alignment or FREE wiper blades with every car service',
        'short'    => 'FREE wheel alignment or wiper blades with every service',
        'cta'      => 'Claim on WhatsApp',
        'badge'    => 'Free alignment or wipers',
        'whatsapp' => 'Hi YMO, I would like to book a car service with the free wheel alignment or free wiper blades offer.',
    ),

    'warranty_badge'   => 'Up to 6 months warranty on eligible service work',

    'warranty_summary' => 'Eligible periodic service and repair work includes a limited warranty on labour and on parts supplied by YMO, subject to fair use and proper maintenance. Claim with your booking reference and photos where helpful — we will inspect and resolve valid issues within a reasonable timeframe.',

    'major_service_note' => 'Major / high-km interval service (e.g. 40,000 km): from ₹4,999 for hatchback — includes deeper checks and interval items beyond a routine periodic service.',

    'dealer_comparison_hatchback' => 'Indicative authorised-dealer periodic service for popular hatchbacks often falls in the ₹4,500–₹8,000+ range depending on brand and city.',

    'content_author_byline' => 'YMO service operations team, last reviewed October 2026.',

    'opening_hours'    => array(

        // Hinjewadi workshop (main listing): open every day; Sunday from 8:30 AM (see 'extra').
        'days'  => array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),

        'opens' => '09:00',

        'closes'=> '20:00',

        'extra' => array(
            array('days' => array('Sunday'), 'opens' => '08:30', 'closes' => '20:00'),
        ),

    ),

    'cities' => array(

        'pune' => array(

            'name'        => 'Pune',

            'postal_code' => '411057',

            'gbp_url'     => 'https://share.google/zdztabyzbml7l1uvZ',

            'geo'         => array('latitude' => '18.608087', 'longitude' => '73.722578'), // GBP plus code JP5F+62P (Phase 1, RGIP, Hinjawadi)

            // Additional Pune workshops (each gets its own AutoRepair node in schema).

            'branches'    => array(

                'warje' => array(

                    'name'        => 'Warje',

                    'path'        => 'car-servicing-in-warje-pune',

                    'street'      => 'Shree Control Chowk Road, behind Kakade Laser, Dhayari Phata',

                    'postal_code' => '411041',

                    'gbp_url'     => 'https://share.google/lZb0ckzoHzb9NrFMV',

                    'geo'         => array('latitude' => '18.4442872', 'longitude' => '73.8201239'), // workshop, plus code CRVC+P2 (Dhayari Phata). GBP is named "Warje"; its pin still needs moving here.

                    // Open every day.
                    'opening_hours' => array('days' => array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), 'opens' => '09:00', 'closes' => '20:00'),

                ),

                'punawale' => array(

                    'name'        => 'Punawale',

                    'path'        => 'car-servicing-in-punawale-pune',

                    'street'      => 'Kate Wasti Road, Koyate Nagar, Punawale, Pimpri-Chinchwad',

                    'postal_code' => '411033',

                    // gbp_url: add once the "Your Mechanic Online - Punawale" Business Profile is verified.

                    'geo'         => array('latitude' => '18.6219996', 'longitude' => '73.7303064'), // workshop pin, plus code JPCJ+Q4 (Kate Wasti Road).

                    // Open every day except Tuesday.
                    'opening_hours' => array('days' => array('Monday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), 'opens' => '09:30', 'closes' => '20:00'),

                ),

            ),

        ),

        'indore' => array(

            'name'        => 'Indore',

            'postal_code' => '452016',

            'gbp_url'     => 'https://share.google/qfMNIc64TpYRRm0WP',

            // Workshop pin from the Indore Business Profile (plus code PW2G+HX7). The profile has no street address yet.
            'geo'         => array('latitude' => '22.7014375', 'longitude' => '75.9274375'),

            // Indore Business Profile: open every day, 9 AM–9 PM.
            'opening_hours' => array('days' => array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), 'opens' => '09:00', 'closes' => '20:00'),

        ),

        'nashik' => array(

            'name'        => 'Nashik',

            'postal_code' => '422011',

            'gbp_url'     => 'https://share.google/bDyJTged7DRyDycXF',

            // Workshop pin from the Nashik Business Profile (plus code XRH4+33).
            'geo'         => array('latitude' => '19.9777111', 'longitude' => '73.80524'),

            // Nashik Business Profile: every day 9:30 AM–8 PM.
            'opening_hours' => array('days' => array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), 'opens' => '09:30', 'closes' => '20:00'),

        ),

    ),

);


