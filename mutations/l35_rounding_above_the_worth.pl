# L35_rounding_above_the_worth: xP rounded up counts for more than a worth that is no whole number.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~min($counted, $worth)~;
    $to = q~$counted~;
}
s/\Q$from\E/$to/;
