# CBC_copy_destination_unchecked: A copy adds to a content bank its user may not upload to.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!$contenttype->can_copy($content) || !$destination->can_upload()) {~;
    $to = q~if (!$contenttype->can_copy($content)) {~;
}
s/\Q$from\E/$to/;
