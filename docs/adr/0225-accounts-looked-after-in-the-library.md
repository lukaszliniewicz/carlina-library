# ADR-0225: Accounts can be looked after in the Library

**Status:** Accepted.\
**Date:** 2026-12-29\
**Amends:** ADR-0214\
**Depends on:** ADR-0216, ADR-0220, ADR-0221

## Context

ADR-0214 lets people in by invitation, and leaves the rest to WordPress. In a family that is not enough. A child or a grandparent has no mail address to speak of, somebody forgets a password in a library that sends no mail, and a person who wants another name or picture has to find their way through an administration made for websites. ADR-0214 turned down accounts made for others, because the maker then knows the password and it stands in a message for ever. That objection goes when the password has to be replaced before it opens anything.

## Decision

1. **An administrator makes an account** with a name, a user name, a password, one of the three roles and what it sees. A mail address is not needed. The page can make a password up, and shows it once.
2. **A password that somebody else chose opens one thing: the page on which its owner chooses another.** The login leads there. It is the page of WordPress for a new password, so that nothing new handles one. This can be left out for each account, for somebody who could not cope with it.
3. **An administrator changes the role, sets a new password and closes an account.** Only accounts with one of the three roles, or none, and no right beside it. Never an administrator's, and never one's own: nobody takes over the site or locks themselves out on this page.
4. **Closing hands over what others need.** Works and collections go to whoever closes the account. What the person read, noted and connected is deleted, and links they gave to others end, the old kind too, whose secret is kept with the work. Private works of the one that lie on a lent private shelf of the other come off it, because a shelf lends what belongs to its owner, and now all of it would.
5. **Everybody looks after their own account** in My Library: name, picture, mail address, password, connected reading apps and assistants, and other browsers in which they are logged in. A new address or password needs the present one, and after ten wrong tries it takes a pause. Whether an address belongs to somebody else is said only after the password.
6. **Only in a browser that is logged in.** Assistants and other programs, which have passwords of their own, change nothing here and do not reach the page of one's own account, whoever they belong to. As before, a program of an administrator may read the list of accounts (`GET /accounts`), and is told that it can change none of them.
7. **The picture is made anew**, small and square, so that nothing a camera wrote into it stays. All its frames together may have 25 megapixels, since unpacking them takes the server's memory. It is shown wherever WordPress is asked for an avatar.
8. **On in a closed library of one person, and otherwise a switch.** It is not there at all where others keep the accounts: with BuddyPress, on a network of sites and beside a host that takes members in, as with invitations.

## Consequences

- The maker of an account can set its password again and so get into it. An administrator could do that before; the person sees it, because their own password does not work any more.
- A new password does not disconnect reading apps and assistants. The page says so and offers it.
- Whoever knows the address of a picture can open it, except in the image's closed library, where uploads are behind the login.
- WordPress's own profile page and its routes for users stay as they are. They ask for no present password, and an application password reaches them with all the rights of its owner. Points 5 and 6 are about the Library's pages.
- An account that WordPress or another plugin gave a right of its own is left to WordPress.

## Alternatives considered

- **Pages of our own for the login and the new password.** More that can go wrong, in the place where it matters most.
- **A code in the message instead of a password.** That is the invitation, which stays, and suits people who have a browser at hand when the message comes.
- **Leaving pictures to Gravatar.** It tells another company who reads here, and needs a mail address.
