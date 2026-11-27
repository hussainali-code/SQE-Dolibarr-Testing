#!/bin/bash
# ============================================================
#  a11y-fix.sh — accessibility fix for the "Correct stock" form
#  (finding AXE-F1, axe rule "label", impact CRITICAL)
#
#  Problem: product/stock/tpl/stockcorrection.tpl.php prints the captions
#  "Number of units", "Unit purchase price", "Movement label", "Inventory code"
#  in plain <td> cells. The inputs have no <label>, so a screen reader announces
#  them as "edit text" with no name.
#  Fix:     wrap each caption in <label for="<input id>"> and give the label
#           input the id "movementlabel".
#
#  Usage:   bash tests/team/accessibility/a11y-fix.sh apply    (after "before" scans)
#           bash tests/team/accessibility/a11y-fix.sh revert   (back to upstream)
#           bash tests/team/accessibility/a11y-fix.sh diff     (show the change)
#  The change is made inside the running container only (upstream code is not
#  in this repo); scripts/reset.sh also restores the original.
# ============================================================
set -e
export MSYS_NO_PATHCONV=1   # stop Git-Bash on Windows rewriting /var/www/... paths
CONTAINER=sqe_dolibarr_web
FILE=/var/www/html/product/stock/tpl/stockcorrection.tpl.php

case "$1" in
  apply)
    docker exec "$CONTAINER" sh -c "[ -f $FILE.orig ] || cp $FILE $FILE.orig"
    docker exec "$CONTAINER" sed -i \
      -e 's|<td class="fieldrequired">'"'"'.\$langs->trans("NumberOfUnit").'"'"'</td>|<td class="fieldrequired"><label for="nbpiece">'"'"'.\$langs->trans("NumberOfUnit").'"'"'</label></td>|' \
      -e 's|<td>'"'"'.\$langs->trans("UnitPurchaseValue").'"'"'</td>|<td><label for="unitprice">'"'"'.\$langs->trans("UnitPurchaseValue").'"'"'</label></td>|' \
      -e 's|<td>'"'"'.\$langs->trans("MovementLabel").'"'"'</td>|<td><label for="movementlabel">'"'"'.\$langs->trans("MovementLabel").'"'"'</label></td>|' \
      -e 's|<input type="text" name="label" class="minwidth400"|<input type="text" name="label" id="movementlabel" class="minwidth400"|' \
      -e 's|<td>'"'"'.\$langs->trans("InventoryCode").'"'"'</td>|<td><label for="inventorycode">'"'"'.\$langs->trans("InventoryCode").'"'"'</label></td>|' \
      "$FILE"
    echo "Fix applied. Changed lines:"
    docker exec "$CONTAINER" grep -n '<label for=' "$FILE"
    ;;
  revert)
    docker exec "$CONTAINER" sh -c "[ -f $FILE.orig ] && cp $FILE.orig $FILE && echo 'Reverted to upstream file.' || echo 'Nothing to revert.'"
    ;;
  diff)
    docker exec "$CONTAINER" sh -c "diff -u $FILE.orig $FILE || true"
    ;;
  *)
    echo "Usage: $0 apply|revert|diff"; exit 1 ;;
esac
