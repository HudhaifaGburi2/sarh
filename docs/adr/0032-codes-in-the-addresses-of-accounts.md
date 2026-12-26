# ADR 0032: a code in the addresses of accounts, never a number

Date: 2026-12-27. Status: the code and its last letter for companies and brokers are the owner's; the rest is ours.

## Why

The address of an account was `/account/1/requests`. Nobody could open another's account with it, because every page asks who is
signed in (`Partners`), but a number says how many clients we have and invites people to try the next one. The owner asked for
a secure and professional address: a random code that ends with a letter for the type of account.

## Decisions

- **`/account/k7m4q9tzw2c/requests`**: ten random signs, then the letter of the type. No signs that look alike.
- **The letters** are in one place, `OrganizationType::letter()`: `c` for merchants, `f` for factories, `t` for transport companies,
  `b` for customs brokers. Another type has to be given its own there, and a test checks that no two are the same.
- **The letter opens nothing.** It is not stored: when staff change the type of a company, its code gets the new letter by itself and the random
  part stays, so links that were sent before still open.
- **The code is not a key.** Who may open the page is asked every time, as before. A code that is somebody else's answers like one that does not exist: 404.
- **Customs files and their papers** have a random code too, without a letter. Trucks keep their tracking number, which is random already and is written on papers.
- **Links with a number**, in WhatsApp messages sent before this, lead to the new address for whoever may open them. For everybody else a
  number that exists looks like one that does not.
- **Not changed**: the admin, which only staff open, and the number of a load in the driver app. Drivers read and say that number on the phone, it
  stands on the load itself, and only approved drivers who may see the load can open it.

`tests/Feature/Accounts/AddressesTest.php` tries every address of the accounts, by code and by number, from each type of company, and gets nothing of another's.
