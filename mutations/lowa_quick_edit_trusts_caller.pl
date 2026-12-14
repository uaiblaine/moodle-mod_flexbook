# LOWA_quick_edit_trusts_caller: util::quick_edit() takes the item by id without tying it to the context.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $item = self::require_item_in_context($id, $context);

        // Locked in the editor UI~;
    $to = q~        $item = $DB->get_record('flexbook_items', ['id' => $id], '*', MUST_EXIST);

        // Locked in the editor UI~;
}
s/\Q$from\E/$to/;
