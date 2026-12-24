# L09_posted_override_mark_kept: the browser sends the mark of an override.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~unset($detail->xpOverridden, $detail->overriddenXp, $detail->overriddenPercent);~;
    $to = q~unset($detail->overriddenPercent);~;
}
s/\Q$from\E/$to/;
