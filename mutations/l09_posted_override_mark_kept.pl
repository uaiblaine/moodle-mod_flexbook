# L09_posted_override_mark_kept: the browser sends the mark of an override.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$detail->timedeleted, $detail->xpOverridden, $detail->overriddenXp);~;
    $to = q~$detail->timedeleted);~;
}
s/\Q$from\E/$to/;
