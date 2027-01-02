# CBE_restore_hash_binds_any_item: A restore binds an item found by its hash that the restoring user may not use.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            && \ivplugin_contentbank\main::can_use_content(
                (int) $file->itemid,
                (int) $this->get_courseid(),
                (int) $this->task->get_userid()
            )
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
