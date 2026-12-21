<?php

use App\Models\Buyer;
use App\Models\Inspection;
use App\Models\Item;
use App\Models\Lead;
use App\Models\LetterOfCredit;
use App\Models\Order;
use App\Models\Principal;
use App\Models\Shipment;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Attachments
|--------------------------------------------------------------------------
|
| `types`: key => model that can hold files (the model implements Attachable and uses HasAttachments). Reading files needs the
| model's `view` ability, adding and removing them needs `update`, so no extra permissions exist.
| `extensions`: the allowlist, checked against the file's content and its name.
| Files are private: they are downloaded through the API, never served by nginx. Size: uploads.max_mb.
|
*/

return [

    'types' => [
        'user' => User::class,
        'buyer' => Buyer::class,
        'principal' => Principal::class,
        'item' => Item::class,
        'lead' => Lead::class,
        'inspection' => Inspection::class,
        'order' => Order::class,
        'letter_of_credit' => LetterOfCredit::class,
        'shipment' => Shipment::class,
    ],

    /*
    | Record types whose files carry a kind (and an optional expiry date): type => [kind => label].
    | Only these extensions are accepted for them; the size limit is uploads.max_mb.
    */
    'kinds' => [
        'buyer' => ['trade_licence' => 'Trade licence', 'certificate' => 'Certificate', 'agreement' => 'Agreement', 'other' => 'Other'],
        'principal' => ['bb_permission' => 'Bangladesh Bank permission copy', 'certificate' => 'Certificate', 'agreement' => 'Agreement', 'other' => 'Other'],
        'item' => ['datasheet' => 'Datasheet', 'image' => 'Image', 'catalogue' => 'Catalogue', 'other' => 'Other'],
        'lead' => ['enquiry' => 'Enquiry', 'specification' => 'Specification', 'other' => 'Other'],
        'inspection' => ['report' => 'Inspection report', 'photo' => 'Photo', 'certificate' => 'Certificate', 'other' => 'Other'],
        'order' => ['buyer_po' => 'Buyer purchase order', 'contract' => 'Contract', 'other' => 'Other'],
        'letter_of_credit' => ['lc_copy' => 'LC copy', 'amendment' => 'Amendment', 'other' => 'Other'],
        'shipment' => ['commercial_invoice' => 'Commercial invoice', 'packing_list' => 'Packing list', 'bill_of_lading' => 'Bill of lading or air waybill', 'certificate_of_origin' => 'Certificate of origin', 'insurance' => 'Insurance certificate', 'inspection_certificate' => 'Inspection certificate', 'photo' => 'Photo', 'other' => 'Other'],
    ],

    'kind_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx'],

    'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'csv', 'txt', 'docx', 'xlsx'],

    // Under the uploads disk. nginx refuses this path (see docker/nginx).
    'directory' => 'private/attachments',

];
