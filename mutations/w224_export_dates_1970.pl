# W224_export_dates_1970: the export dates a completion never reached.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!empty($data->timecompleted)) {~;
    $to = q~if (true) {~;
}
s/\Q$from\E/$to/;
