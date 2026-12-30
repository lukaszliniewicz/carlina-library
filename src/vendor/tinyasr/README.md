# TinyASR

Turns speech into text in the browser, for spoken notes (ADR-0234).

- Upstream: <https://github.com/dkaraush/tinyasr>
- Commit: `c2e03f26442ab2e4b9e14c3919a85eede2f86d84`
- File: `web/tinyasr.wasm`, unchanged: SIMD128, one thread
- Interface: `include/tinyasr.h` of that commit, version 10
- Licence: Apache License 2.0, see `LICENSE` beside this file
- SHA-256: `feaf674f85b66ff80243397f3c10f103d5eef92ffae277490601ea45af2eb0e7`

The language packs are not here. A library fetches those that its administrator chooses from the same commit; their
checksums stand in `Free_Library_Speech_Models`. Program and packs belong together: change the commit, this checksum and
those in one step.
