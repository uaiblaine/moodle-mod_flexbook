# W228_report_risk_undeclared: the report capability warns of no personal data.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~RISK_XSS | RISK_PERSONAL~;
    $to = q~RISK_XSS~;
}
s/\Q$from\E/$to/;
