# R_timeended_never_lowered: A later timeended on the survivor is not replaced by the earlier one.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ OR timeended > :earliest)~;
    $to = q~)~;
}
s/\Q$from\E/$to/;
