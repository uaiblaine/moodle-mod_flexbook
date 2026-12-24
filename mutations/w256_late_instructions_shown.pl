# W256_late_instructions_shown: instructions that arrive late open over another page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (token !== renderToken) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
