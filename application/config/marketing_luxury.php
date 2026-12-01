<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Content for the luxury pages (view: marketing/luxury).
 * Keys match 'luxury_key' on the page entries: hub, bmw, mercedes, audi.
 * Only claims the site already makes elsewhere (business config, parts policy, terms).
 */
return array(
    'common' => array(
        'trust' => array(
            array('icon' => 'verified', 'label' => 'OEM, OES or brand-approved parts'),
            array('icon' => 'request_quote', 'label' => 'Itemised estimate before any work'),
            array('icon' => 'local_shipping', 'label' => 'Free pick-up and drop in Pune'),
            array('icon' => 'star', 'label' => 'Rated 4.8 on Google'),
        ),
        'estimate_points' => array(
            'We go through it line by line and tell you what is actually due now',
            'You get our itemised price, with parts as per our parts policy',
            'Nothing extra is fitted without your approval',
        ),
        // Illustration only: shown with an "Example" label.
        'estimate_example' => array(
            array('item' => 'Engine oil and filter service', 'tag' => 'Due now'),
            array('item' => 'Brake fluid replacement', 'tag' => 'Due now'),
            array('item' => 'Front brake pads', 'tag' => 'Can wait'),
            array('item' => 'Cabin air filter', 'tag' => 'Due now'),
            array('item' => 'Throttle body cleaning', 'tag' => 'Not needed yet'),
        ),
        'process' => array(
            array('title' => 'Send us the details', 'text' => 'Your model and the dealer estimate or the problem, on WhatsApp.'),
            array('title' => 'Free pick-up', 'text' => 'Our driver collects the car from your home or office in Pune.'),
            array('title' => 'Diagnostics and estimate', 'text' => 'Computer diagnostics and an inspection, then an itemised estimate.'),
            array('title' => 'Work you approve', 'text' => 'Only the approved items, with photo and video updates on WhatsApp.'),
            array('title' => 'Delivery', 'text' => 'Car back at your door. For most jobs you pay on delivery.'),
        ),
        'workshop_text' => 'Work is performed by trained technicians using workshop lifts, computer diagnostics, and brand-appropriate oils and fluids.',
        'workshop_images' => array(
            array('src' => '/assets/img/marketing/luxury/lux-workshop-lifts.webp', 'alt' => 'Cars on lifts inside the YMO workshop in Pune', 'w' => 1200, 'h' => 633),
            array('src' => '/assets/img/marketing/luxury/lux-workshop-bay.webp', 'alt' => 'Service bay with lifts at the YMO workshop in Pune', 'w' => 1200, 'h' => 667),
        ),
        'hero_image' => '/assets/img/marketing/luxury/lux-hero-workshop.webp',
    ),

    'hub' => array(
        'eyebrow'  => 'Luxury car care · Pune',
        'h1'       => 'Luxury car service in Pune',
        'lead'     => 'Independent servicing and repairs for Mercedes-Benz, BMW, Audi and more, with free pick-up, photo and video updates, and an itemised estimate before any work.',
        'brand'    => 'luxury car',
        'wa'       => 'Hi YMO, I have a service estimate for my luxury car. Can you review it and quote?',
        'brands'   => array(
            array('name' => 'BMW', 'href' => '/bmw-car-service-in-pune', 'models' => '3 Series, 5 Series, X1, X3', 'from' => '₹20,000'),
            array('name' => 'Mercedes-Benz', 'href' => '/mercedes-car-service-in-pune', 'models' => 'C-Class, E-Class, GLC', 'from' => '₹25,000'),
            array('name' => 'Audi', 'href' => '/audi-car-service-in-pune', 'models' => 'A4, A6, Q3, Q5', 'from' => '₹20,000'),
        ),
        'other_brands' => 'Jaguar, Land Rover, Volvo, Porsche and Jeep',
        'price_note'   => 'Periodic service typically starts from ₹20,000 for BMW and Audi and from ₹25,000 for Mercedes-Benz, depending on the model and what is due.',
    ),

    'bmw' => array(
        'eyebrow' => 'BMW · Pune',
        'h1'      => 'BMW service in Pune',
        'lead'    => 'Independent BMW servicing for the 3 Series, 5 Series, X1, X3 and more, with free pick-up, photo and video updates, and an itemised estimate before any work.',
        'brand'   => 'BMW',
        'wa'      => 'Hi YMO, I have a service estimate for my BMW. Can you review it and quote?',
        'models'  => array('3 Series', '5 Series', 'X1', 'X3'),
        'jobs_intro' => 'Common Pune jobs include oil service (long-life specs), brake fluid intervals, cooling system checks, and iDrive-related electrical diagnostics.',
        'from'    => '₹20,000',
        'price_note' => 'Periodic service typically from ₹20,000 depending on model and service scope.',
    ),

    'mercedes' => array(
        'eyebrow' => 'Mercedes-Benz · Pune',
        'h1'      => 'Mercedes-Benz service in Pune',
        'lead'    => 'Independent Mercedes-Benz servicing for the C-Class, E-Class, GLC and more, with free pick-up, photo and video updates, and an itemised estimate before any work.',
        'brand'   => 'Mercedes-Benz',
        'wa'      => 'Hi YMO, I have a service estimate for my Mercedes-Benz. Can you review it and quote?',
        'models'  => array('C-Class', 'E-Class', 'GLC'),
        'jobs_intro' => 'Common jobs include ASSYST-based service items, brake and suspension wear on city roads, and AC performance in summer.',
        'from'    => '₹25,000',
        'price_note' => 'Periodic service typically from ₹25,000 depending on model and service scope.',
    ),

    'audi' => array(
        'eyebrow' => 'Audi · Pune',
        'h1'      => 'Audi service in Pune',
        'lead'    => 'Independent Audi servicing for the A4, A6, Q3, Q5 and more, with free pick-up, photo and video updates, and an itemised estimate before any work.',
        'brand'   => 'Audi',
        'wa'      => 'Hi YMO, I have a service estimate for my Audi. Can you review it and quote?',
        'models'  => array('A4', 'A6', 'Q3', 'Q5'),
        'jobs_intro' => 'Common jobs include quattro underbody checks, DSG/transmission service intervals, and turbo petrol oil-grade compliance.',
        'from'    => '₹20,000',
        'price_note' => 'Periodic service typically from ₹20,000 depending on model and service scope.',
    ),
);
