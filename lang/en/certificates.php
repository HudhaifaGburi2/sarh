<?php

return [
    'resources' => ['one' => 'loading certificate', 'many' => 'Loading certificates', 'sheet' => 'Excel file', 'sheets' => 'Manufacturers\' files'],
    'status' => ['needs_review' => 'Needs review', 'confirmed' => 'Confirmed', 'void' => 'Void'],
    'basis' => ['manufacturer' => 'Manufacturer\'s file', 'staff' => 'Typed by staff', 'photo' => 'Driver\'s photo'],
    'papers' => ['weigh_slip' => 'Weighbridge slip', 'certificate' => 'Loading certificate', 'receipt' => 'Delivery receipt'],
    'journal' => 'Certificate :number, :weight',
    'fields' => [
        'certificate_no' => 'Certificate number', 'issued_on' => 'Certificate date', 'net_kg' => 'Net weight (t)', 'volume_l' => 'Volume (litres)', 'seals' => 'Seal numbers', 'left_at' => 'Left the site at',
        'driver_name' => 'Driver on the certificate', 'plate' => 'Truck on the certificate', 'product' => 'Product on the certificate', 'consignee' => 'Consignee', 'status' => 'Status', 'basis' => 'Source',
        'shipment' => 'Shipment', 'problems' => 'To look at', 'photo' => 'Photo', 'confirmed_at' => 'Confirmed', 'reason' => 'Reason', 'site' => 'Loading site', 'file' => 'Excel file',
        'other' => 'Other columns in the manufacturer\'s file', 'by' => 'By', 'uploaded' => 'Uploaded', 'driver' => 'Driver',
    ],
    'hints' => [
        'seals' => 'Type each number, then press Enter.', 'left_at' => 'Leave it empty when it is not given.', 'compare' => 'Read from the photo',
        'empty' => 'No certificate yet. It comes from the manufacturer\'s file or the driver\'s photo, or you enter it.', 'not_needed' => 'This site gives no certificate.', 'unread' => 'The photo was not read automatically. Type the values from it.',
        'sheet' => 'The trucks at this site without a certificate. The manufacturer fills in the empty columns and returns the file as it is.', 'upload' => 'The xlsx file as the manufacturer returned it. Moved or extra columns are fine, and uploading a file again repeats nothing.',
    ],
    'problem' => [
        'number_missing' => 'The certificate number is missing.', 'number_used' => 'The certificate number belongs to another shipment.', 'date_missing' => 'The certificate date is missing.', 'date_future' => 'The certificate date is in the future.', 'left_future' => 'The time it left is in the future.',
        'date_early' => 'The certificate is older than the driver\'s assignment.', 'weight_missing' => 'The weight is missing or unclear.', 'weight_far' => 'The weight is far from the planned load.', 'density' => 'The weight does not fit the litres.',
        'over_tank' => 'The volume is larger than the tank.', 'driver' => 'The driver\'s name is different.', 'plate' => 'The plate number is different.', 'product' => 'The product is different.', 'seals_missing' => 'There are no seal numbers.',
        'seals_repeated' => 'A seal number is there twice.', 'seal_used' => 'A seal number belongs to another shipment.', 'photo_differs' => 'The driver\'s photo says something else.', 'photo_unclear' => 'Some values in the photo are unclear.',
    ],
    'actions' => [
        'enter' => 'Enter the certificate', 'review' => 'Review the certificate', 'confirm' => 'Confirm the certificate', 'confirm_text' => 'I looked at the paper and accept these:', 'void' => 'Void the certificate',
        'void_text' => 'Its number and seals are free again. The shipment stays where it is.', 'photo' => 'Add a photo of the certificate', 'open_photo' => 'Open the photo', 'open' => 'Open the shipment', 'save' => 'Save',
        'download' => 'Download a sheet for a site', 'upload' => 'Upload a returned sheet', 'original' => 'Download the file as it came',
        'saved_confirmed' => 'Certificate confirmed', 'saved_review' => 'Saved. Something needs a look', 'photo_saved' => 'Photo saved',
    ],
    'sheet' => [
        'name' => 'Certificates', 'file' => 'certificates',
        'columns' => [
            'row' => 'No.', 'certificate_no' => 'Certificate number', 'issued_on' => 'Certificate date', 'driver_name' => 'Driver', 'plate' => 'Truck number', 'region' => 'Plate region', 'volume' => 'Litres', 'weight' => 'Tons',
            'product' => 'Product', 'consignee' => 'Consignee', 'seal' => 'Seal :n', 'left_at' => 'Left at', 'tracking' => 'Shipment number',
        ],
        'result' => ['confirmed' => 'Confirmed', 'needs_review' => 'Needs review', 'refused' => 'Not accepted', 'unchanged' => 'Already there', 'empty' => 'Not filled in yet'],
        'why' => [
            'unknown_tracking' => 'This shipment number is not known at this site.', 'unknown_plate' => 'No truck with this number waits for a certificate at this site.', 'many' => 'This truck has more than one shipment. Write the shipment number.',
            'voided' => 'Our staff took this certificate back. The same row does not count again.',
            'no_truck' => 'There is neither a shipment number nor a truck number.',
        ],
        'errors' => ['driver_columns' => 'We did not find the columns of the driver\'s form in the file. It needs a column for the name and at least two more, such as the ID number and the plate.', 'format' => 'The file could not be opened. Save it as xlsx and upload it again.', 'columns' => 'There is no column “رقم البوجر” in this file. Use the sheet we sent.', 'rows' => 'The file has more than :count rows.', 'empty' => 'No truck waits for a certificate at this site.'],
        'report' => 'Result of the file', 'nothing' => 'There is no certificate written in this file. Fill in the coloured columns, save the file and send it.', 'line' => 'Row',
    ],
    'notify' => ['review' => 'A certificate needs review: :tracking', 'open' => 'Review'],
];
