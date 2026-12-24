# W242_lowered_page_keeps_its_xp: a page counts for more than it is worth today.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~min((float) $detail->xp, $worth)~;
    $to = q~(float) $detail->xp~;
}
s/\Q$from\E/$to/;
