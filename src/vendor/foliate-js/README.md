# foliate-js `mobi.js`

Vendored into Carlina Library so the Kindle reader can parse MOBI and AZW3
files without another dependency.

- Upstream: <https://github.com/johnfactotum/foliate-js>
- Commit: `78914aef4466eb960965702401634c2cb348e9b1`
- File: `mobi.js`
- Licence: MIT, see `LICENSE` beside this file
- SHA-256 of `mobi.js` upstream: `016526df13a9f11ee6671a8c74346e1cf41fe6bdfe50165fdcbf744f015694f3`
- SHA-256 of `mobi.js` here: `7c24f209c8dea14225b7d9729142544503a069ada59b957bcff4d44381dce8cd`

Three places differ from upstream, each marked with "Carlina Library" in the
file:

1. `huffcdic()` refuses a table with a code of no length, which would be read
   for ever.
2. `getIndexData()` refuses values that go on past the end of a record, for the
   same reason.
3. `createDocument()` of a KF8 book reads a section that is not well-formed as
   HTML, as `loadSection()` does.

When the file is updated, make these changes again unless upstream has them, and
change both hashes.
