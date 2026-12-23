# Grading in Timeline

How positions, periods and arrows are scored. An overview of the plugin is in the [README](../README.md).

## Positions

For a card at distance *d* from its target, with tolerance *t* and falloff margin *f*:

- *d* ≤ *t*: 100%
- *t* < *d* < *t* + *f*: falls in a straight line from 100% to 0%
- beyond that: 0%, or the credit for correct order if that rule is on

A card at the right position in the wrong lane earns reduced credit.

When cards snap to the ticks, the form refuses a target that no card can reach within its tolerance and names the
nearest tick instead. Questions with such a target that were imported, or saved before version 1.1.0, are graded from
the nearest tick, so that the right answer always earns full marks.

## Periods

A card with an end stands for a period. Both ends are scored as above, and the card earns the mean of the two. With
overlap scoring, the card instead earns the share of the placed and the right period that overlaps, and full credit when
both ends are within their tolerance.

## Total score

The position score is the weighted mean of all cards. The arrow score is the F1 value of the arrows drawn against the
arrows expected, that is, the harmonic mean of precision and recall. Hybrid questions combine both with the weight set
in the question. Each placed distractor is deducted at the end.

## Alternative scoring methods

The rules above are the standard scoring. Another method can be chosen for each part under *Grading*:

- **Positions, all or nothing per card:** full credit inside the tolerance window (both ends of a period, and the right
  lane where lanes count), nothing otherwise.
- **Positions, order only:** each pair of cards with different targets is checked. A card earns the share of its pairs
  placed in the right order. Distances, tolerances and lanes do not count.
- **Arrows, exact match only:** full credit when exactly the expected arrows are drawn, each with the right label;
  otherwise nothing.

## Quiz statistics

The response analysis lists each card as right, too early, too late, near its place but out of order, in the wrong lane
or not placed. Each expected arrow is listed separately (drawn, wrong label, reversed, missing), with one additional
line for arrows nobody expected.
