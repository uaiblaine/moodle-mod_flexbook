# BF_pack_import_not_atomic: a pack import whose sequence write fails keeps the rows it had written.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $DB->delete_records_list('flexbook_items', 'id', $newids);
        } else {~;
    $to = q~            $newids = $newids;
        } else {~;
}
s/\Q$from\E/$to/;
