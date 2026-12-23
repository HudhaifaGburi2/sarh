<?php

// News for the driver, in the app and on the phone's screen (App\Enums\NewsKind). No amounts and no customers: others see the screen too.
return [
    'title' => 'News', 'new' => 'New', 'none' => 'No news yet', 'none_text' => 'New loads and everything about your trip arrive here.', 'open' => 'News, :count new',
    'reason' => 'Reason: :reason',
    'approved' => ['title' => 'You are approved', 'text' => 'Welcome. Look at the loads and take one that suits you.'],
    'sent_back' => ['title' => 'Your registration needs a correction', 'text' => ':reason'],
    'new_load' => ['title' => 'New load: :product', 'text' => 'From :from to :to. The first driver gets it.'],
    'place_offered' => ['title' => 'A place is free for you', 'text' => ':product from :from to :to. Answer before :time.'],
    'offer_expired' => ['title' => 'The load is no longer available', 'text' => ':product from :from to :to.'],
    'trip_given' => ['title' => 'You have a new trip', 'text' => ':product from :from to :to. Open "My trip" for the details.'],
    'trip_cancelled' => ['title' => 'Your trip is cancelled', 'text' => ':product from :from to :to. :reason'],
    'certificate_again' => ['title' => 'Photograph the certificate again', 'text' => 'We did not find the certificate in the photo. Take the whole paper, clearly, before you drive on.'],
    'paid' => ['title' => 'We recorded a payment for you', 'text' => ':product to :to. The details are in "My pay".'],
    'fee_changed' => ['title' => 'The pay for your trip has changed', 'text' => ':product to :to. Open the app to see the new pay.'],
    'paper_expiring' => ['title' => ':paper: expires soon', 'text' => 'It expires on :date. Renew it and send its photo, so that you do not miss loads.'],
    'points' => ['title' => 'You earned :points', 'text' => ':why. You have :total now.'],
    'level_up' => ['title' => 'You reached the level :level', 'text' => ':gains'],
    'reward_approved' => ['title' => 'Your reward is approved', 'text' => ':reward. We will contact you to hand it over.'],
    'reward_given' => ['title' => 'You received your reward', 'text' => ':reward. Thank you for driving with us.'],
    'reward_refused' => ['title' => 'We could not give you the reward', 'text' => ':reward. The points are back in your balance. :reason'],
    'customs_cleared' => ['title' => 'Your papers are cleared at :border', 'text' => 'The road is open. Open "My trip" and tell us when you have crossed.'],
    'customs_papers' => ['title' => 'Photograph your papers for customs', 'text' => 'Missing: :papers. Take the photos in "My file" so that you do not wait at the border.'],
    'push' => [
        'title' => 'Shall we tell you about new loads?', 'text' => 'Your phone rings for a new load or a place that came free, and never at night.', 'yes' => 'Yes, tell me', 'later' => 'Later',
        'on' => 'Notifications are on for this phone.', 'blocked' => 'Notifications are blocked on your phone. Allow them in the browser\'s settings for this site.',
        'none' => 'We could not turn on notifications on this phone. Your news is here whenever you open the app.',
        'waiting' => ['title' => 'The internet is back', 'text' => 'Open the app so that we can send your trip\'s steps.'],
    ],
];
