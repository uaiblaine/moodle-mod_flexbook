# DD_cli_filters_combined: Two filters may be given together.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (count(array_filter([$instanceid, $cmid, $courseid])) > 1) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
