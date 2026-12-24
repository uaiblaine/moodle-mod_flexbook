# L18_report_waits_for_ever: the report waits for data that will not come.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        window.console.error(error);
        $('#background-loading').hide();
~;
    $to = q~        window.console.error(error);
~;
}
s/\Q$from\E/$to/;
