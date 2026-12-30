# ADR-0214: People come in by invitation

**Status:** Accepted.\
**Date:** 2026-12-27\
**Depends on:** ADR-0211, ADR-0213\
**Amended by:** ADR-0225, which lets an administrator make an account with a password as well

## Context

A library in containers has one owner. To let somebody else in, that owner had to open WordPress's own user administration, choose among roles that say nothing about books, think of a password and send it. Opening registration to everybody is no answer for a library that shows strangers only its login page. On a site where a community plugin or a host takes members in, the Library must not open a second door.

## Decision

1. **An administrator invites one person with a link.** It works once, within seven days, and makes one account. The person chooses their own name and password on a page of the library and is logged in afterwards.
2. **It gives one of three roles:** Reader, Contributor or Librarian, with a sentence each about what they can do. Never administrator, and never a role that somebody has changed so that it can run the site.
3. **It is built like the links of ADR-0213:** a fingerprint in the database, the secret part behind the `#` and then in a header, one answer for every invitation that opens nothing, a page without anything else of the library, open before a closed door has a say.
4. **Its maker is asked for again when it is used.** Somebody who is no administrator any more has let nobody in.
5. **One account or none.** The account and the mark that the invitation is used are written together, with the invitation held. Of two people with the same link one comes in.
6. **Not where others take members in.** With BuddyPress, on a network of sites or beside a host that takes members in there is no setting, no tab and no route that answers. Elsewhere it is off until somebody switches it on. The setup does that for a library "for me and people I let in".
7. **Mail is an extra.** The address can always be copied. When the site can send mail, the invitation goes there too, and the list says whether it was sent. A library in containers gets a mail server from its settings; only encrypted connections are used, and its password stays in a file of the owner's.

## Consequences

- One new table, made by the upgrade. Invitations that were used, ended or ran out are deleted after ninety days by the daily clean-up, and those that name an account go with it.
- An invitation that was passed on lets in whoever opens it first. The owner sees who that was.
- Another plugin that ends the transaction while an account is made leaves the Library to take the account back itself. Should the server stop in just that moment, an account with the invited role stays and the invitation is still open. The owner sees both.
- A name or an address that is taken has to be said to whoever makes an account. Twenty such tries end the invitation, so it does not serve to find out who is there.
- An agent that an administrator has allowed to share can invite as well: it can do what that person can do, and the accounts it made stay when it is disconnected.
- Without a mail server a forgotten password is set by the owner, and the login page offers nothing else.

## Alternatives considered

- **WordPress's own registration.** It is open to everybody or to nobody, and asks for mail to work.
- **Making the account for them and sending a password.** The owner then knows it, and it stands in a message for ever.
- **A code to type in.** Short enough to type is short enough to guess.
