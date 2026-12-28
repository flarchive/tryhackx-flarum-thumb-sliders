# Thumb Sliders

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/tryhackx/flarum-thumb-sliders.svg)](https://packagist.org/packages/tryhackx/flarum-thumb-sliders) [![Donate: XMR · BTC · ETH](https://img.shields.io/badge/donate-XMR%20%C2%B7%20BTC%20%C2%B7%20ETH-f26822.svg)](https://github.com/TryHackX/flarum-thumb-sliders#support-the-project)

A [Flarum](https://flarum.org) extension that shows **the images of the first post next to every topic** in the discussion list: a small slider in the list, or a whole wall of posters.

![The discussion list with thumbnails](assets/list.webp)

## Support the project

Thumb Sliders is free and open source under the MIT license, written and maintained in spare time. If it is useful to you, please consider a donation. Any amount helps. Thank you!

<table>
  <thead>
    <tr><th>Currency</th><th>Network</th></tr>
  </thead>
  <tbody>
    <tr><td><b>Monero</b> (XMR)</td><td>Monero</td></tr>
    <tr><td colspan="2"><code>45hvee4Jv7qeAm6SrBzXb9YVjb8DkHtFtFh7qkDMxS9zYX3NRi1dV27MtSdVC5X8T1YVoiG8XFiJkh4p9UncqWGxHi4tiwk</code></td></tr>
    <tr><td><b>Bitcoin</b> (BTC)</td><td>Bitcoin (on-chain)</td></tr>
    <tr><td colspan="2"><code>bc1qncavcek4kknpvykedxas8kxash9kdng990qed2</code></td></tr>
    <tr><td><b>Ethereum</b> (ETH)</td><td>Ethereum (mainnet)</td></tr>
    <tr><td colspan="2"><code>0xa3d38d5Cf202598dd782C611e9F43f342C967cF5</code></td></tr>
  </tbody>
</table>

Send each coin only over the network named beside it; a transfer made over a different network may
never arrive. The same addresses are on the home page of
[tracker.tryhackx.org](https://tracker.tryhackx.org/), so each one can be checked against a second
source before you send.

## What it does

**In the list**
- Finds images added with BBCode, Markdown and [FoF Upload](https://github.com/FriendsOfFlarum/upload), in the order of the post. Images inside spoilers and content hidden from guests, emoji, avatars, icons and SVG files are left out.
- Images change all the time, all the time except under the mouse, only under the mouse, or never, separately for computers and phones. People who ask their system for less motion, or save data, always see a still image.
- The width on a computer and on a phone, and the shape: 2:3, 1:1 or 16:9.
- A topic without an image can show nothing, a tile in the colour and with the icon of its tag, a built-in picture or your own image, also a different one for every tag.
- Thumbnails can be limited to chosen tags, or blurred in them until the mouse is over the topic.

**Poster view**
- A switch above the list turns it into a grid of posters with the title, the rating, and the views and replies below it. The browser remembers the choice, and chosen tags can open as posters by themselves.

![Poster view](assets/posters.webp)

**Small copies on your own server** (off by default)
- Within a minute after a topic is posted or edited, the scheduler makes 300 × 450 WebP files, about 20 KB each. The list then loads only these: it is light, rows do not jump, and foreign servers do not see who reads the forum.
- An image that failed three times on different days is dead and no longer shown. The panel lists the topics with dead images and can check them again.
- A copy is deleted when no topic shows the image any more.

**Elsewhere**
- The author of a topic, and everyone who may rename it, can choose its thumbnail or turn it off.
- Links pasted on Discord, Facebook and similar sites can show the title and the thumbnail. Skipped when FoF SEO is on.
- A small image next to every topic in the search window.

## Requirements

- Flarum `^2.1`, PHP `^8.3`
- Small copies need the [Flarum scheduler](https://docs.flarum.org/console#schedulerun).

## Installation and updates

```sh
composer require tryhackx/flarum-thumb-sliders     # update: composer update tryhackx/flarum-thumb-sliders
php flarum migrate
php flarum cache:clear
```

Then turn the extension on in the administration panel.

## Settings

![The administration panel](assets/panel.webp)

| Setting | Default | What it does |
|---|---|---|
| Show thumbnails | On | Turns off only the thumbnails. The layout of the row and the avatar settings stay. |
| Width on a computer / on a phone | 150 / 56 px | 50 to 400 and 40 to 120. |
| Shape | 2:3 | Images are cropped to it. |
| Images per topic | 5 | 1 to 20. |
| Time of one image | 1200 ms | 1000 to 10000. |
| Changing images, computer / phone | All the time | Or under the mouse, or never. |
| Posters instead of the list | Off | A switch above the list, with the list or the posters first. |
| Show only in / blur in | – | Tags. |
| Where images may come from | Anywhere | Or only this forum, or this forum and the servers you list. |
| Skip smaller / larger than | 50 / 5000 px | Checked when the post gives the size; the smaller limit also when the image loads. |
| Make small copies | Off | See above. |
| Image in the search window / in shared links | Off | |
| Topics without images | Nothing | Or a tile, a built-in picture, your own image. |
| Avatars, computer / phone | Show | Hide the author's avatar when there is an image, when there is any thumbnail, or always. Shared with [Topic Rating](https://github.com/TryHackX/flarum-topic-rating). |

## The command

`php flarum thumb-sliders:make` runs every minute through the scheduler. By hand it can also take `--all` (look at every topic again and try the dead images once more) and `--clear` (delete every small copy).

## Works with

[Topic Rating](https://github.com/TryHackX/flarum-topic-rating), [Magnet Link](https://github.com/TryHackX/flarum-magnet-link), [FoF Discussion Views](https://github.com/FriendsOfFlarum/discussion-views) and `flarum/tags`: ratings, views and tags stand in one column at the end of the row.

![On a phone](assets/phone.webp)

## Development

This part is only for people who change the code. **The tests run on a throw-away database of their own (SQLite, unless you choose another one), never on the database of a forum.** An installed extension uses the database of your forum, and `php flarum migrate` makes its tables there.

```sh
composer install && composer test:setup && composer test
cd js && npm ci && npm test && npm run build
```

`js/src/forum/discussionListLayout.js`, `js/src/admin/avatars.js`, `less/discussion-list.less` and `locale/shared` are the same in Topic Rating; `shared.lock` keeps their checksums.

## License

[MIT](LICENSE)
