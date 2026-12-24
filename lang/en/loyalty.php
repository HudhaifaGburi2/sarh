<?php

// The drivers' loyalty program (ADR 0017): in the driver app and the admin.
return [
    'reason' => [
        'trip_home' => 'Trip inside Iraq', 'trip_abroad' => 'Trip abroad', 'clean_trip' => 'Clean delivery', 'holiday_trip' => 'Trip during Eid', 'invite' => 'A new driver through you',
        'reward' => 'A reward you chose', 'given_back' => 'Points returned to you', 'correction' => 'Correction by the company',
    ],
    // How points are earned, in the driver app.
    'how' => [
        'trip_home' => 'Every trip inside Iraq', 'trip_abroad' => 'Every trip across a border', 'clean_trip' => 'Seals whole, full weight and a photo of the receipt', 'holiday_trip' => 'A trip during Eid', 'invite' => 'A driver you invited finished a first trip',
    ],
    'kind' => ['cash' => 'Cash', 'fuel' => 'Fuel', 'truck' => 'For the truck', 'family' => 'For the family', 'travel' => 'Travel'],
    'status' => ['requested' => 'Waiting for approval', 'approved' => 'Approved', 'given' => 'Handed over', 'refused' => 'Refused', 'cancelled' => 'Called off by the driver'],
    'count' => ':count point|:count points',
    'trips' => ':count trip|:count trips',
    'early' => '{1} You can take new loads a minute before others|[2,*] You can take new loads :count minutes before others',
    'notify' => ['title' => ':name chose a reward', 'text' => ':reward, :points', 'open' => 'Open the requests'],
    // The driver app
    'app' => [
        'points' => 'Your points', 'level' => 'Your level', 'open' => 'My points and rewards',
        'trips' => 'You finished :trips in the last 12 months', 'next' => ':left more to reach :level', 'top' => 'You are at the highest level',
        'held' => 'Because of late cancellations, new loads open to you together with everybody until :date. Was there a good reason? Message us.',
        'gains' => 'What you get', 'levels' => 'Levels', 'from' => 'From :trips a year', 'start' => 'From the first trip',
        'rewards' => 'Rewards', 'no_rewards' => 'No rewards right now', 'choose' => 'Choose', 'missing' => ':points short', 'stock' => ':count left',
        'sure' => 'We take :points from your balance and contact you to hand over the reward.', 'yes' => 'Yes, I want it', 'no' => 'Back', 'chosen' => 'We have your choice. We will contact you soon.',
        'status' => ['requested' => 'We are looking at it', 'approved' => 'Approved, we will contact you', 'given' => 'You have it', 'refused' => 'Not possible, your points are back', 'cancelled' => 'You called it off, your points are back'],
        'not_yet' => 'Drivers of the higher levels go some minutes ahead. Each trip you finish brings you closer.',
        'closed' => 'The program is paused now, and your points are kept. A question about a reward? Message us.',
        'requests' => 'What you chose', 'cancel' => 'Call off and return the points',
        'earn' => 'How to earn points', 'history' => 'Your points so far', 'no_history' => 'Your points are counted when your first trip is closed.',
        'invite' => 'Invite a driver you know', 'invite_text' => 'Send them the link. When they finish a first trip with us, we add :points for you.', 'invite_button' => 'Send on WhatsApp', 'invite_message' => 'I drive with Sarh Al-Ofuq. Register with this link:',
    ],
    // The admin
    'nav' => 'Driver loyalty',
    'resources' => ['request' => ['one' => 'reward request', 'many' => 'Reward requests'], 'reward' => ['one' => 'reward', 'many' => 'Rewards']],
    'tabs' => ['waiting' => 'Waiting for approval', 'to_give' => 'To hand over', 'done' => 'Finished', 'all' => 'All'],
    'fields' => [
        'driver' => 'Driver', 'reward' => 'Reward', 'points' => 'Points', 'cost' => 'Cost to us', 'status' => 'Status', 'note' => 'Note', 'asked_at' => 'Chosen at', 'handled_by' => 'By',
        'name_ar' => 'Name in Arabic', 'name_en' => 'Name in English', 'kind' => 'Kind', 'stock' => 'In stock', 'unlimited' => 'No limit', 'is_active' => 'Shown to drivers', 'chosen' => 'Times chosen',
        'level' => 'Level', 'trips' => 'Trips in the last 12 months', 'balance' => 'Points balance', 'inviter' => 'Invited by', 'held' => 'Not ahead of others because of late cancellations, until', 'reason' => 'Reason', 'at' => 'Date', 'trip' => 'Shipment', 'by' => 'By', 'none' => 'No points yet',
    ],
    'hints' => [
        'stock' => 'Leave empty for no limit. It goes down by one with each choice.', 'cost' => 'Only for the report. Drivers do not see it.', 'worth' => 'Worth of the points: :value',
        'correct_zero' => 'Enter a number other than zero.',
        'refuse' => 'The driver reads the reason and gets the points back.', 'give' => 'Does the driver have the reward?', 'approve' => 'The driver hears that the reward is ready, and then you agree on how to hand it over.',
        'correct' => 'A new line is added to the points, and the driver reads the reason.', 'correct_points' => 'Write a negative number to take points away.', 'closed' => 'The program is closed: points are counted, and drivers do not see them until you open it in the settings.',
    ],
    'actions' => ['approve' => 'Approve', 'give' => 'Handed over', 'refuse' => 'Refuse', 'correct' => 'Correct the points', 'approved' => 'Approved', 'given' => 'Recorded as handed over', 'refused' => 'Refused, and the points went back', 'corrected' => 'Points corrected'],
    'stats' => [
        'waiting' => 'Waiting for approval', 'waiting_text' => ':count to hand over', 'owed' => 'Points drivers have', 'owed_text' => 'Worth :value if all are spent',
        'cost' => 'Rewards cost this year', 'cost_text' => ':count handed over', 'per_trip' => 'Cost for each trip', 'per_trip_text' => 'Over :count trips closed this year',
    ],
    'settings' => [
        'title' => 'Loyalty program', 'saved' => 'Loyalty program saved', 'program' => 'Program',
        'is_open' => 'The program is open to drivers', 'is_open_hint' => 'Points are counted before it opens too, so nobody loses their first trips.',
        'name_ar' => 'Program name in Arabic', 'name_en' => 'Program name in English', 'point_usd' => 'What a point costs us (USD)', 'point_usd_hint' => 'For the worth of the points in the report. Drivers do not see it.',
        'early_access' => 'New loads open to the higher levels first', 'early_access_hint' => 'Can be changed for each load before it is published. Has no effect until the program is open.',
        'points' => 'Points', 'points_hint' => 'A change counts for trips closed from now on. Never points for speed.',
        'levels' => 'Levels', 'levels_hint' => 'The level follows from the trips closed in the last 12 months. The first level starts at zero.', 'add_level' => 'Add a level',
        'level_ar' => 'Name in Arabic', 'level_en' => 'Name in English', 'level_trips' => 'From how many trips a year', 'level_early' => 'Minutes ahead of others', 'gain_ar' => 'Other benefits in Arabic', 'gain_en' => 'Other benefits in English',
        'late' => 'Late cancellations', 'late_hint' => 'Who cancels late or does not come this often does not go ahead of others for new loads until the time has passed. An accepted excuse does not count, and points and level stay as they are.',
        'late_limit' => 'After how many late cancellations', 'late_limit_hint' => 'Zero: late cancellations have no effect.', 'late_days' => 'Within how many days',
        'holidays' => 'Eid days', 'holidays_hint' => 'A trip on the road on one of these days earns the Eid points. Enter the dates each year.', 'add_holiday' => 'Add a holiday', 'holiday_name' => 'Holiday', 'holiday_from' => 'From', 'holiday_to' => 'To',
        'holiday_order' => 'The last day cannot be before the first.',
        'zero' => 'One of the levels has to start at zero.',
    ],
];
