# X_sequence_accepts_foreign_ids: A reorder accepts an id from another activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($foreignids) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
