/** Paragraph and table tools shared by the two referral editors. */
export function setupReferralDocumentTools(field,editor,{restore,remember,command,save}) {
    const list=field.querySelector('[data-editor-list]'),panel=field.querySelector('[data-editor-table-tools]');
    const toggle=field.querySelector('[data-editor-table-toggle]'),color=field.querySelector('[data-editor-table-color]');
    const status=field.querySelector('[data-editor-table-status]'),actions=[...field.querySelectorAll('[data-editor-table-action]')];
    let cell=null;
    const elementAtCaret=()=>{const selection=getSelection();const node=selection?.anchorNode;return node?.nodeType===Node.ELEMENT_NODE?node:node?.parentElement;};
    const table=()=>cell?.isConnected&&editor.contains(cell)?cell.closest('table'):null;
    const sync=()=>{
        const element=elementAtCaret();if(!element||!editor.contains(element))return;
        cell=element.closest('td,th');const current=table(),parent=element.closest('ol,ul');
        list.value=parent?(parent.style.listStyleType||(parent.tagName==='UL'?'disc':'decimal')):'';
        actions.forEach(button=>button.disabled=!current);
        if(current){
            const rgb=getComputedStyle(cell).borderTopColor.match(/\d+/g);
            if(rgb?.length>=3)color.value='#'+rgb.slice(0,3).map(value=>Number(value).toString(16).padStart(2,'0')).join('');
            status.textContent=`Selected table: ${current.rows.length} rows, ${current.rows[0]?.cells.length||0} columns.`;
        }else status.textContent='Choose rows and columns to insert a table. Select a table cell to edit its rows, columns or border color.';
    };
    ['mouseup','keyup','input','focus'].forEach(event=>editor.addEventListener(event,sync));
    list.addEventListener('change',()=>{
        const style=list.value;restore();const parent=elementAtCaret()?.closest('ol,ul');
        if(!style){if(parent)command(parent.tagName==='UL'?'insertUnorderedList':'insertOrderedList');}
        else{
            const tag=['disc','circle','square'].includes(style)?'UL':'OL';
            if(parent?.tagName!==tag)command(tag==='UL'?'insertUnorderedList':'insertOrderedList');
            const selection=getSelection(),range=selection.rangeCount?selection.getRangeAt(0):null;
            editor.querySelectorAll(tag.toLowerCase()).forEach(node=>{
                if(range?.intersectsNode(node))node.style.listStyleType=style;
            });
        }
        remember();save();sync();
    });
    toggle.addEventListener('click',()=>{panel.hidden=!panel.hidden;toggle.setAttribute('aria-expanded',String(!panel.hidden));});
    const styleCell=node=>{node.style.border=`1px solid ${color.value}`;node.style.padding='8px';node.style.verticalAlign='top';};
    const finish=()=>{remember();save();sync();};
    field.querySelector('[data-editor-table-insert]').addEventListener('click',()=>{
        const rows=field.querySelector('[data-editor-table-rows]'),columns=field.querySelector('[data-editor-table-columns]');
        if(!rows.value||!columns.value){status.textContent='Enter the number of rows and columns first.';(!rows.value?rows:columns).focus();return;}
        if(!rows.reportValidity()||!columns.reportValidity())return;
        restore();if(elementAtCaret()?.closest('table')){status.textContent='Place the cursor outside the current table to insert another table.';return;}
        const token=`table-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        const node=document.createElement('table');node.dataset.referralTableToken=token;node.style.width='100%';node.style.borderCollapse='collapse';node.style.tableLayout='fixed';
        const body=node.createTBody();
        for(let r=0;r<Number(rows.value);r++){
            const row=body.insertRow();for(let c=0;c<Number(columns.value);c++){const td=row.insertCell();styleCell(td);td.append(document.createElement('br'));}
        }
        command('insertHTML',node.outerHTML+'<p><br></p>');
        // Move the caret into the table just inserted without affecting another editor.
        const selection=getSelection(),inserted=editor.querySelector(`[data-referral-table-token="${token}"]`);
        inserted?.removeAttribute('data-referral-table-token');
        cell=inserted?.rows[0]?.cells[0];if(cell){const next=document.createRange();next.selectNodeContents(cell);next.collapse(true);selection.removeAllRanges();selection.addRange(next);}
        finish();
    });
    const recolor=()=>{const current=table();if(!current)return;current.querySelectorAll('td,th').forEach(node=>node.style.border=`1px solid ${color.value}`);save();};
    color.addEventListener('input',recolor);
    actions.forEach(button=>button.addEventListener('mousedown',event=>event.preventDefault()));
    actions.forEach(button=>button.addEventListener('click',()=>{
        const current=table();if(!current)return;restore();const row=cell.parentElement,index=cell.cellIndex;
        const focusCell=node=>{cell=node;const range=document.createRange();range.selectNodeContents(node);range.collapse(true);const selection=getSelection();selection.removeAllRanges();selection.addRange(range);};
        const removeTable=()=>{const paragraph=document.createElement('p');paragraph.append(document.createElement('br'));current.replaceWith(paragraph);cell=null;focusCell(paragraph);};
        switch(button.dataset.editorTableAction){
            case 'row-after':{
                if(current.rows.length>=20){status.textContent='A table can contain up to 20 rows.';return;}
                const added=current.insertRow(row.rowIndex+1);for(const old of row.cells){const td=added.insertCell();td.style.cssText=old.style.cssText;td.append(document.createElement('br'));}focusCell(added.cells[0]);break;
            }
            case 'column-after':{
                if(row.cells.length>=10){status.textContent='A table can contain up to 10 columns.';return;}
                for(const existing of current.rows){const td=existing.insertCell(index+1);td.style.cssText=existing.cells[index].style.cssText;td.append(document.createElement('br'));}focusCell(row.cells[index+1]);break;
            }
            case 'delete-row':if(current.rows.length===1)removeTable();else{const next=current.rows[row.rowIndex===0?1:row.rowIndex-1].cells[0];row.remove();focusCell(next);}break;
            case 'delete-column':if(row.cells.length===1)removeTable();else{for(const existing of current.rows)existing.deleteCell(index);focusCell(row.cells[Math.max(0,index-1)]);}break;
            case 'delete-table':removeTable();break;
        }
        editor.focus();finish();
    }));
    editor.addEventListener('keydown',event=>{
        if(event.key!=='Tab'||event.ctrlKey||event.metaKey||event.altKey)return;
        const selected=elementAtCaret()?.closest('td,th');if(!selected)return;
        const cells=[...selected.closest('table').querySelectorAll('td,th')],index=cells.indexOf(selected),next=cells[index+(event.shiftKey?-1:1)];
        if(next){event.preventDefault();const range=document.createRange();range.selectNodeContents(next);range.collapse(true);const selection=getSelection();selection.removeAllRanges();selection.addRange(range);finish();}
    });
}
