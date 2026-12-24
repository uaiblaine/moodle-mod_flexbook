# L23_deletion_names_no_outcome: a deleted page leaves the ratings of its outcome.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                (int) $deleteditem->annotationid,
                $unlinked
~;
    $to = q~                (int) $deleteditem->annotationid
~;
}
s/\Q$from\E/$to/;
