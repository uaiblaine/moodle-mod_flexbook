# L39_posted_share_kept: the browser sends the share of an override.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$detail->overriddenXp, $detail->overriddenPercent);~;
    $to = q~$detail->overriddenXp);~;
}
s/\Q$from\E/$to/;
