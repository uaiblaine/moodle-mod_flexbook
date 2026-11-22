# The reading gate and the `flexbook:readingstate` event

`amd/src/reading_gate.js` (`mod_flexbook/reading_gate`) holds the player's next-page button while the
page on screen has content below the fold that the learner has not scrolled to the end. This
document is the contract for a page that embeds the player, such as `format_mtube`, which opens
Flexbook in a same-origin frame.

## When next is held

Next is held for one of two reasons, and the button (`#nextanno`) shows a lock for either:

- **Reading.** The page has content that scrolls and the learner has not reached its end (95 % of it,
  or 48 px from the bottom). A press on next does not navigate: it scrolls the content down by
  85 % of its visible height and shows a toast, so pressing next repeatedly reaches the end. The
  next button, the swipe and the right arrow key are held; previous, the chapter list and links
  to a page are not.
- **Completion.** The page tracks completion, is not completed, and prevents skipping (the
  activity's setting or the page's own) or is locked until completed. This is the rule
  `validateAnnotationAccess()` in `view.js` applies; both read `completionHolds()` in the gate
  module. Pressing next keeps its existing behaviour: a toast and no navigation.

The reading gate never applies to an editor of the activity, when the activity was complete when
the page loaded (`isCompleted` from `view.php`), to a page completed when it opened, to a page
this user already read to the end in this browser (`localStorage`, key
`mod_flexbook/readinggate/<userId>`, the 500 newest interaction ids), or to the end screen. Content
that fits, or that cannot be read (a frame of another origin), counts as read after 600 ms without
anything to scroll. A frame still loading holds that for up to 10 seconds, and so does a PDF.js viewer
whose pages have not arrived: the gate measures when the first page shows.

The button keeps its focus, tooltip and click while held: it carries `aria-disabled="true"`, never
`disabled`, and its `aria-label` and tooltip say why. When next is released on the same page, the
button gets a brief ring.

## The event

Every change is dispatched on the player's `document` as a `CustomEvent` named
`flexbook:readingstate` (bubbling), with this `detail`:

| Field | Type | Meaning |
|---|---|---|
| `id` | number, or `'endscreen'` | The interaction on screen. |
| `index` | number | Its 1-based position among the pages the counter counts ("Page n/N"); 0 for a page the counter does not count; `total` on the end screen. |
| `total` | number | How many pages the counter counts. |
| `islast` | boolean | It is the last page of the sequence: next goes to the end screen. False on the end screen. |
| `held` | boolean | Next is held, for either reason. |
| `read` | boolean | There is nothing left to read: the page was read to the end, fits, cannot be measured, or is exempt from the reading gate (see above). True on the end screen. |

The event fires only when one of these fields changes, so it is safe to act on every one.

## For a listener that attaches late

The last state is mirrored on the player's `<body>`:

- `data-fb-page-read`: `"1"` or `"0"`, the last `read`.
- `data-fb-last-page`: `"1"` or `"0"`, the last `islast`.

Neither is present before the first page opens. A parent page reads them from
`iframe.contentDocument.body.dataset` once the frame has loaded, then listens on
`iframe.contentDocument` for the event. Each load of the frame is a new document: listen again.
