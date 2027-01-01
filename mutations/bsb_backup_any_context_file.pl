# BSB_backup_any_context_file: Join the content bank file of an item whatever context it lives in.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~ON fi.contentid = f.itemid AND f.contextid = cc.contextid~;
    $to = q~ON fi.contentid = f.itemid~;
}
s/\Q$from\E/$to/;
