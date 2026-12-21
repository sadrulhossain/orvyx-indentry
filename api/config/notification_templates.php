<?php

/*
|--------------------------------------------------------------------------
| Notification templates
|--------------------------------------------------------------------------
|
| The code decides which notifications exist: key => defaults. Seeding copies each into the
| notification_templates table, where wording and channels are edited in the admin. {name} style
| placeholders are replaced with the data passed to App\Support\Notify::send().
|
*/

return [

    'account.password_changed' => [
        'subject' => 'Your password was changed',
        'body' => 'Hello {name}, an administrator changed your password. If you did not expect this, contact your administrator.',
        'in_app' => true,
        'email' => true,
    ],

    'lead.assigned' => [
        'subject' => 'Lead {code} assigned to you',
        'body' => 'Hello {name}, the lead {code} "{title}" is now yours to follow up.',
        'in_app' => true,
        'email' => false,
    ],

    'activity.assigned' => [
        'subject' => 'New task: {subject}',
        'body' => 'Hello {name}, you have a new {type} due {due}: {subject}.',
        'in_app' => true,
        'email' => false,
    ],

    'approval.requested' => [
        'subject' => 'Approval needed: {code}',
        'body' => 'Hello {name}, {requester} asks you to approve quotation {code} ({reasons}).',
        'in_app' => true,
        'email' => false,
    ],

    'approval.decided' => [
        'subject' => 'Quotation {code} was {outcome}',
        'body' => 'Hello {name}, your request for quotation {code} was {outcome} by {decider}. {note}',
        'in_app' => true,
        'email' => false,
    ],

    'shipment.shipped' => [
        'subject' => 'Shipment {code} has shipped',
        'body' => 'Hello {name}, shipment {code} of order {order} has left.',
        'in_app' => true,
        'email' => false,
    ],

    'shipment.arrived' => [
        'subject' => 'Shipment {code} has arrived',
        'body' => 'Hello {name}, shipment {code} of order {order} has arrived.',
        'in_app' => true,
        'email' => false,
    ],

];
