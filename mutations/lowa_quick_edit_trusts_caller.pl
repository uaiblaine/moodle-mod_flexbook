# LOWA_quick_edit_trusts_caller: util::quick_edit() takes the item by id without tying it to the context.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$item = self::require_item_in_context($id, \context::instance_by_id($contextid, MUST_EXIST));~;
    $to = q~$item = $DB->get_record('flexbook_items', ['id' => $id], '*', MUST_EXIST);~;
}
s/\Q$from\E/$to/;
