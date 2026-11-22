# RSC_retry_rewrites_unchanged: An unchanged retry entry is written again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($stored[$key] !== $entry) {~;
    $to = q~if (true) {~;
}
s/\Q$from\E/$to/;
