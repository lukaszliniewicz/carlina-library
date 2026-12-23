# Reading apps

The catalogue can be browsed and downloaded from reading apps such as KOReader,
Readest, Librera and Thorium, over OPDS 1.2, and KOReader and Readest can keep
your place in a book. The decisions behind it are in
[ADR-0192](adr/0192-reading-apps.md) and
[ADR-0193](adr/0193-reading-position-sync.md).

## Switching it on

An administrator turns on **Reading apps** in Library Management. It is off by
default. Each approved member can then make a password for each of their apps in
**My Library**. A password opens only the catalogue feed and what it offers, is
shown once and can be withdrawn on its own. Switched off again, the addresses no
longer exist and the passwords are kept.

The site needs pretty permalinks. Use HTTPS: without it the password travels in
the clear, as the login does.

## The two addresses

Both sit below the catalogue page. If that page's slug is `library`:

| Address                 | Who sees what                                                                                                        |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `/library/opds/`        | Asks for your user name or email and an app password, and shows what you may download on the website                 |
| `/library/opds/public/` | Never asks, ignores passwords and cookies, and shows what a visitor may download. Only where the catalogue is public |

## What is in the feed

Besides search, the first page offers these lists. One that would be empty is
left out.

- **New:** the newest works first.
- **My books:** what you have saved in My Library, the last saved first. Not in
  the public tree.
- **Authors:** by name, with everything of theirs that you may see.
- **Topics:** the content categories, sub-topics inside their parent.
- **Collections:** those the website shows you, subcollections inside, each in
  the order of its page on the website.
- **All titles:** by title. A part of a larger work stands under the title of the
  whole, followed by its own.

A periodical, or any other work without a file of its own, is not listed itself:
its issues or parts are, in all of these lists. One that is saved in My Library or
kept in a collection stands for all its parts, in their order on the website. Search
finds them by the title of the whole as well as their own.

Works with a cover have it in the feed as a JPEG, whatever the website stores,
because many apps cannot show WebP. It is made when an app first asks for it and
kept in the folder `reading-app-covers` below the Library's upload folder, under a
name that cannot be guessed. The daily cleanup deletes pictures not used for 30
days, and all of them once reading apps are switched off.

## Adding the catalogue to an app

Add an OPDS catalogue with the full address of your site followed by one of the
paths above. For the first one, give the user name as well as the password.

- **KOReader:** tap the top of the screen, then the magnifying glass and **OPDS
  catalog**. The menu at the top left has **Add catalog**.
- **Readest:** the plus sign in the search bar, then **Online Library** and **Add
  Catalog**. It accepts any certificate for a new catalogue: turn **Allow
  Self-Signed Certificate** off when your site has a valid one.
- **Librera** and **Thorium:** add the address among their catalogues.

KOReader 2026.07.1 and Readest 0.12.26 were tried with this feed: both browse, page,
search and download with the password.

## Keeping your place

The address is the catalogue page's followed by `/sync`, for example
`https://your-site.example/library/sync`. Sign in with your user name or email
and an app password. Accounts cannot be made from the app.

- **KOReader:** open a book, then **Progress sync** in the tools menu. Set the
  **Custom sync server** to the address and choose **Login**, not Register. Leave
  **Document matching method** at **Binary**: by file name, the Library cannot
  tell which of its books you mean. Tick **Automatically keep documents in sync**,
  or send and fetch your place from the same menu.
- **Readest:** open a book and its **Settings**, then **Integrations** and
  **KOReader** under **Reading Sync**. Replace the server address there. When the
  places differ it asks which one to keep.

Both were tried in the versions above, with each other and with the website's
reader. Readest sent nothing for one small test book, whose chapters are a single
page each.

Between two apps your place is passed on exactly, also for books that are not in
the Library. Up to 5,000 books are kept for each person, the oldest going first.

The Library knows its EPUB and PDF files by their content, which it works out
after a file has been downloaded or read, and otherwise in the background. Of a
linked file it reads only a few small parts from the source; one that has changed
since it was added is first compared as a whole, as for a download. A source that
cannot be reached is tried again later. A server that does not answer byte ranges
is left out, as its files cannot be downloaded from the Library either.

- In the website's reader, the place from your app is offered when it is the
  later one: the page of a PDF, the start of the chapter of an EPUB.
- To an app, the Library sends a PDF's page, and for an EPUB a chapter only when
  it lies after the one the app has reached.

Writing notes into a PDF on the device changes the file, which is then treated as
another book. Only you see your places in the Library; they are in your personal
data export and are removed with your account.

## What a feed leaves out

- works without a document file that you may download (audio, video and
  subtitles are not documents here);
- files at outside addresses, because an app might send your password there;
- material that belongs to a course;
- parts whose type is hidden from the catalogue, such as the chapters of a book
  that has a file of its own. They are still listed under their authors.

A page holds thirty works at most and can hold fewer, because course material and
the rare work you see but may not download are removed after the page is read. For
the same reason an author, topic, collection or shelf that holds nothing else leads
to an empty page.

## If downloads fail

File addresses end in the format, such as `.pdf` or `.epub`, because some apps
read the type from it. A web server rule that serves such endings only from disk
will answer 404 before WordPress is asked; let requests below the `opds` path
reach WordPress. Cover addresses have no such ending for this reason. Encrypted
files are always sent whole.
