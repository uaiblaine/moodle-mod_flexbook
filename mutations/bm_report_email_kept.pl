# BM_report_email_kept: Every client-side report row keeps the address, whoever reads it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~            if (!$showemail) {
                unset($record->email);
            }
~;
    $to0 = q~~;
}
s/\Q$from0\E/$to0/;
