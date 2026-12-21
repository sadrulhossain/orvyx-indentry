<?php

/*
| Leads, activities and the calendar.
*/

return [

    'lead_sources' => ['referral' => 'Referral', 'visit' => 'Visit', 'phone' => 'Phone', 'email' => 'Email', 'web' => 'Web', 'other' => 'Other'],

    // Pipeline order. "won" and "lost" end a lead.
    'lead_stages' => ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'quoted' => 'Quoted', 'won' => 'Won', 'lost' => 'Lost'],

    'activity_types' => ['call' => 'Call', 'visit' => 'Visit', 'email' => 'Email', 'meeting' => 'Meeting', 'task' => 'Task'],

    // Longest range the calendar feed answers, in days.
    'calendar_max_days' => 62,

];
