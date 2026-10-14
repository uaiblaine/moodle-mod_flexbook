# AR_restore_details_unguarded: A completion detail that does not decode is read anyway.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!is_object($detail) || !isset($detail->id) || !is_scalar($detail->id)) {
                continue;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
