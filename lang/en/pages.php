<?php

// Home and content pages (App\Models\Page), their blocks and Settings › Company.
return [
    'draft' => 'Draft: this page is not published and only staff can see it.',

    'blocks' => [
        'hero' => ['label' => 'Opening', 'hint' => 'Full-screen section at the top: a photo, the film from the General tab if there is one, a heading and buttons.'],
        'statement' => ['label' => 'Statement', 'hint' => 'One large sentence that appears line by line, under the horizon rule.'],
        'showcase' => ['label' => 'Product showcase', 'hint' => 'Each published category fills the screen in its colour, with its photo and three facts from its grades. Read from the catalogue.'],
        'featured_grades' => ['label' => 'Featured grades', 'hint' => 'A horizontal rail of the featured grade cards (or the first published grades).'],
        'feature_list' => ['label' => 'Numbered list', 'hint' => 'Numbered steps or points beside the heading, two to eight of them.'],
        'stat_row' => ['label' => 'Figures', 'hint' => 'The figures from Settings › Company, counting up when they appear. Hidden while empty.'],
        'split' => ['label' => 'Photo and text', 'hint' => 'One of the page photos on one side, text on the other, with an optional link.'],
        'markets_map' => ['label' => 'Markets map', 'hint' => 'The active markets on a map of the region, with routes from the loading port in southern Iraq.'],
        'logo_strip' => ['label' => 'Partner logos', 'hint' => 'Inspection partners and certification bodies from Settings › Company. Hidden while empty.'],
        'gallery' => ['label' => 'Photo gallery', 'hint' => 'Photos chosen from the page photos, with their captions.'],
        'site_photos' => ['label' => 'Photos from our sites', 'hint' => 'A gallery that clients swipe and open full screen. It shows the photos in the Photos tab of this page, in that order: those of our sites, or those of tests. Only real photos of our sites and work belong here. Hidden while there are none.'],
        'faq' => ['label' => 'Questions', 'hint' => 'Questions and answers that open on tap.'],
        'rich_text' => ['label' => 'Text', 'hint' => 'Long text in Markdown: headings, lists and links.'],
        'contact' => ['label' => 'Contact details', 'hint' => 'Address, hours, email and phone from Settings, and the office map.'],
        'cta_band' => ['label' => 'Quotation call to action', 'hint' => 'A band at the end of the page with “Request quotation” and “Chat with sales”.'],
    ],

    'showcase' => [
        'nav' => 'Product categories',
        'grades' => 'Grades',
        'grade_count' => '{1} One grade|[2,*] :count grades',
        'standards' => 'Standards',
        'ports' => 'Loading ports',
    ],

    'rail' => [
        'all' => 'All grades',
        'previous' => 'Previous grades',
        'next' => 'Next grades',
    ],

    'photos' => [
        'gallery' => 'Photos from our sites',
        'previous' => 'Previous photos',
        'next' => 'Next photos',
    ],

    'map' => [
        'label' => 'Map of the region: shipping routes from the loading port in southern Iraq to :count of our markets.',
        'origin' => 'Loading port',
        'market' => 'Market we supply',
        'list' => 'Our markets',
    ],

    'faq' => [
        'title' => 'Questions',
    ],

    'cta' => [
        'title' => 'Tell us what you need and we will come back with a quotation.',
    ],

    'contact' => [
        'address' => 'Address',
        'hours' => 'Office hours',
        'email' => 'Email',
        'phone' => 'Phone',
        'open_map' => 'Open in Maps',
        'whatsapp_message' => 'Hello, I would like to ask about your products.',
    ],

    'links' => [
        'products.index' => 'Products',
        'quote.create' => 'Request a quotation',
        'about' => 'About',
        'quality' => 'Quality',
        'logistics' => 'Logistics',
        'markets' => 'Markets',
        'contact' => 'Contact',
    ],

    'admin' => [
        'nav' => 'Content',
        'one' => 'Page',
        'many' => 'Pages',
    ],

    'fields' => [
        'page' => 'Page',
        'blocks' => 'Sections',
        'content' => 'Content',
        'add_block' => 'Add a section',
        'is_published' => 'Published',
        'is_visible' => 'Shown on the page',
        'hidden' => 'hidden',
        'updated_at' => 'Last edited',
        'film' => 'Opening film',
        'title' => 'Title',
        'summary' => 'Short description',
        'seo_title' => 'Search title',
        'seo_description' => 'Search description',
        'eyebrow' => 'Small heading',
        'lead' => 'Introduction',
        'text' => 'Text',
        'body' => 'Text',
        'items' => 'Points',
        'questions' => 'Questions',
        'question' => 'Question',
        'answer' => 'Answer',
        'image' => 'Photo',
        'images' => 'Photos',
        'show' => 'Photos shown',
        'show_sites' => 'Sites and work (all but the lab)',
        'show_lab' => 'Testing (photos of the type Lab)',
        'side' => 'Photo side',
        'side_start' => 'Start of the line',
        'side_end' => 'End of the line',
        'link' => 'Link to',
        'no_link' => 'No link',
        'link_label' => 'Link text',
    ],

    'hints' => [
        'is_published' => 'Visitors do not see an unpublished page; staff see it with a “Draft” banner.',
        'film' => 'A short silent clip (MP4 or WebM, up to 25 MB) played over the opening photo on fast connections only. Under 8 MB is best.',
        'hero_image' => 'Shown on every device, and the picture used when the page is shared.',
        'photos' => 'Choose from the page photos. Add photos first in the Photos tab.',
    ],

    'settings' => [
        'title' => 'Company',
        'office' => 'Office',
        'office_address' => 'Address',
        'office_hours' => 'Office hours',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
        'coordinates_hint' => 'Where the office sits on the map of Iraq on the Contact page.',
        'map_url' => 'Google Maps link',
        'map_url_hint' => 'Optional. Without it the link opens the coordinates.',
        'phone' => 'Office phone',
        'phone_hint' => 'In international form, such as +964 770 123 4567. The sales WhatsApp number is in Settings › Sales.',
        'cr_number' => 'Commercial registration number',
        'social' => 'Social profiles',
        'networks' => ['linkedin' => 'LinkedIn', 'x' => 'X', 'instagram' => 'Instagram', 'facebook' => 'Facebook'],
        'stats' => 'Home page figures',
        'stats_hint' => 'Up to four figures the company stands behind, such as years of experience or markets. The section stays hidden while empty.',
        'add_stat' => 'Add a figure',
        'stat_value' => 'Figure',
        'stat_suffix' => 'Suffix',
        'stat_label' => 'Label',
        'partners' => 'Inspection and certification partners',
        'partners_hint' => 'Only organisations we have a signed relationship with. Logo as SVG, PNG or WebP, up to 512 KB.',
        'add_partner' => 'Add a partner',
        'partner_name' => 'Name',
        'partner_url' => 'Website',
        'partner_logo' => 'Logo',
    ],
];
