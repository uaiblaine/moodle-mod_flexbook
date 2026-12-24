# W203_report_summary_unguarded: the report reads the summary of a detail that has none.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (typeof details.reportView !== 'string') {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
