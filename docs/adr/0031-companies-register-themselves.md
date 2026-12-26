# ADR 0031: companies register themselves, and Google comes before the code

Date: 2026-12-26. Status: accepted by the owner in the project chat; the points under "Our reading" are ours.

## What the owner said

- Factories need a short, clear registration form: what they supply and where they are. Orders are then easier to make, because the
  supplier is found by product, and the location serves drivers, staff and merchants. Other products and factories will follow.
- Factories in Iraq sign in first, then fill in the form, on the website and in the bot. Our team approves them.
- `/account` did not say who it is for and had no registration page.
- On the website, sign-in with Google comes first, because it costs nothing and is easier than WhatsApp. The code on WhatsApp stays as
  the second way. Whoever signs in with Google is asked for a phone number.

## Decisions

- **One door, two pages.** `/account` signs in and says who it is for. `/account/register` starts with the kind of account
  (`AccountKind`) and shows the few questions of that kind. Drivers are sent to the driver app.
- **The kind opens nothing.** `RegisterCompany` makes a pending company and staff approve it with `ApproveCompany`. Until then the
  same person can correct the form, and no order can name the factory.
- **The form of a factory** asks for name, person, products and governorate. Location, trucks a day, bodies and hours are optional.
  The products are the published ones, so a new product in the admin is on the form without a release; anything else is typed.
- **A factory is a company with one loading site**, as before. What it supplies is `product_site`. An order offers those that supply its
  product first, then the others, because a list by itself must not stop a deal.
- **The bot asks the same**, one thing in each message, and only Iraqi numbers are offered it (`Bot\Factory`).
- **Google** (`App\Sso`) through Socialite, for `openid email profile` only. The person is recognised by Google's id for them
  (`linked_identities`), never by e-mail. Another provider is a case of `Provider`.
- **Google proves nothing about a phone.** A number typed after Google is `users.given_phone_e164`, which opens nothing. A
  number we know already (an account, a company's contact, a request) has to be confirmed once with the code, and then the
  Google sign-in belongs to that account (`KeepPhone`). Staff are never signed in this way.
- **A company registered with a typed number** is `contact_unproven`. Requests and orders of the number's real owner never go to it, and
  the office is told to call before approving.

## Our reading, easy to change

- Our team calls the factory before approving; approving sends a message on WhatsApp from the admin.
- Drivers who are on their way to load see the factory's location and the number of its person. The form says so.
- A merchant who came with Google can work at once, but sees requests sent earlier from that number only after confirming it.

## Consequences

- Without the keys the Google button is not there, and all works with the code as before.
- The app has to be published in Google Cloud, or only listed test accounts can sign in.
