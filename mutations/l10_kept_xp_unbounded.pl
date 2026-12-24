# L10_kept_xp_unbounded: the kept XP exceeds what the page is worth by then.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                ? min(max((float) $detail->overriddenXp, 0.0), $max)
~;
    $to = q~                ? (float) $detail->overriddenXp
~;
}
s/\Q$from\E/$to/;
