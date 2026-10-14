# AW_details_unbounded: The interaction details are stored whatever their size.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            strlen($details) > util::INTERACTION_DETAILS_MAX_BYTES
~;
    $to = q~            false
~;
}
s/\Q$from\E/$to/;
