<?php

// The file of drivers for the factory (security permit). The file itself is always in Arabic.
return [
    'name' => 'Drivers',
    'columns' => [
        'row' => 'No.', 'company' => 'Company they load for',
        'full_name' => 'Full name', 'birth_date' => 'Date of birth', 'birth_place' => 'Place of birth', 'governorate' => 'Governorate', 'neighbourhood' => 'Quarter / lane / house',
        'address' => 'Address', 'ration_card_no' => 'Ration card number', 'national_id' => 'National ID number', 'national_id_issuer' => 'National ID issued by', 'civil_register' => 'Civil register / page',
        'mother_name' => 'Mother\'s name', 'wife_name' => 'Wife\'s name',
        'plate_number' => 'Plate number', 'plate_letter' => 'Plate letter', 'plate_region_code' => 'Plate governorate code', 'make' => 'Truck make', 'colour' => 'Truck colour', 'model_year' => 'Truck model year',
        'owner_name' => 'Truck owner', 'chassis_no' => 'Chassis number', 'registration_no' => 'Registration number', 'registration_expires_on' => 'Registration expires',
        'phone' => 'Phone', 'residence_address' => 'Residence address', 'residence_card_no' => 'Residence card number', 'residence_card_issuer' => 'Residence card issued by',
    ],
    'action' => 'Drivers\' file for the factory',
    'text' => 'An Excel file for the security permit: a row for each driver with what is on their form. It holds ID numbers and names of family members, so send it to the factory only. Each download is logged with your name.',
    'company_hint' => 'Written in every row. Change it if they load for another company.',
    'drivers' => 'Drivers', 'fields' => 'What the file holds',
    'gaps' => 'Missing: :names', 'gaps_more' => 'Missing: :names and :count more', 'loaded' => 'Already loaded',
    'download' => 'Download',
    'none' => 'No drivers on this load yet.',
];
