# W204_posted_summary_untyped: a posted summary that is not text is stored.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (isset($detail->reportView) && !is_string($detail->reportView)) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
