# W263_unpacked_area_shared: every import into an activity unpacks into the same place.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$unpackedid = file_get_unused_draft_itemid();~;
    $to = q~$unpackedid = (int) $module;~;
}
s/\Q$from\E/$to/;
