# BD_base_report_view_raw: The base renderer writes the learner's summary raw.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            res += `${escapeHtml(details.reportView)}</span>`;~;
    $to = q~            res += `${details.reportView}</span>`;~;
}
s/\Q$from\E/$to/;
