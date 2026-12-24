# L13_report_title_out_of_reach: a title of the report leaves the tab order.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ role="button" tabindex="0">{{title}}~;
    $to = q~ role="button">{{title}}~;
}
s/\Q$from\E/$to/;
