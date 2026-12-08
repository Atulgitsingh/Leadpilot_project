document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('form').forEach(form=>{form.addEventListener('submit',()=>{const btn=form.querySelector('button[type="submit"],button:not([type])');if(btn&&form.checkValidity()){btn.dataset.old=btn.textContent;btn.disabled=true;btn.textContent='Please wait…';}})});});

document.addEventListener('DOMContentLoaded',()=>{
  const launcher=document.getElementById('aiChatLauncher');
  const panel=document.getElementById('aiChatPanel');
  if(!launcher||!panel)return;
  const close=document.getElementById('aiChatClose');
  const send=document.getElementById('aiChatSend');
  const recipient=document.getElementById('aiChatRecipient');
  const input=document.getElementById('aiChatText');
  const messages=document.getElementById('aiChatMessages');
  const csrf=document.querySelector('input[name="csrf"]')?.value||'';
  const addMessage=(text,kind)=>{const item=document.createElement('div');item.className='ai-bubble '+kind;item.textContent=text;messages.appendChild(item);messages.scrollTop=messages.scrollHeight;};
  launcher.addEventListener('click',()=>{panel.hidden=false;launcher.classList.add('is-hidden');setTimeout(()=>input.focus(),80);});
  close.addEventListener('click',()=>{panel.hidden=true;launcher.classList.remove('is-hidden');});
  send.addEventListener('click',async()=>{
    const id=recipient.value, message=input.value.trim();
    if(!id){addMessage('Please choose an opted-in contact first.','bot');recipient.focus();return;}
    if(!message){input.focus();return;}
    const name=recipient.options[recipient.selectedIndex].text;
    addMessage(message,'user');input.value='';send.disabled=true;send.textContent='Sending…';
    try{
      const body=new FormData();body.append('csrf',csrf);body.append('business_id',id);body.append('message',message);
      const response=await fetch('chat_send.php',{method:'POST',body,credentials:'same-origin'});
      const result=await response.json();
      addMessage(result.message||'Unable to send this message.',result.ok?'bot success':'bot error');
      if(result.ok) recipient.value='';
    }catch(error){addMessage('Could not reach the server. Please try again.','bot error');}
    finally{send.disabled=false;send.textContent='Send ↗';}
  });
  input.addEventListener('keydown',event=>{if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();send.click();}});
});
