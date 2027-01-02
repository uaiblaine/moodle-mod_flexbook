# PKC_pack_items_share_a_path: Two content bank items of one pack that share a file name collide.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$uploaded->rename('/' . $item->id . '/', $filename);~;
    $to = q~$uploaded->rename($uploaded->get_filepath(), $filename);~;
}
s/\Q$from\E/$to/;
