# BC_report_cell_unsanitised: The report returns a content type's cell as it came.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    return sanitiseReportHtml(res);~;
    $to = q~                    return res;~;
}
s/\Q$from\E/$to/;
