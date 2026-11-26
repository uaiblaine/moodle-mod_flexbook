# ISC_source_visibility_unchecked: a source activity the caller cannot see is pasted from.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!$cminfo->uservisible) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
