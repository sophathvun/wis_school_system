import Swal from 'sweetalert2';

export function setupAppointmentBooking(modal) {
    if(!modal)return;
    const form=modal.querySelector('form'),button=form.querySelector('.modal-footer .btn-primary');let busy=false;
    const options=()=>({target:modal,heightAuto:false,buttonsStyling:false,
        background:document.documentElement.dataset.bsTheme==='dark'?'#1f2937':'#fff',
        color:document.documentElement.dataset.bsTheme==='dark'?'#f8fafc':'#1f2937',
        customClass:{container:'support-booking-alert-container',popup:'support-booking-alert',confirmButton:'btn btn-primary'}});
    modal.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    form.addEventListener('submit',async event=>{
        if(event.defaultPrevented)return;
        event.preventDefault();if(busy||!form.reportValidity())return;
        busy=true;button.disabled=true;
        Swal.fire({...options(),title:'Checking availability',text:'Checking the student, staff, room and selected dates before booking.',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{
            const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
            const data=await response.json().catch(()=>({message:'The server could not complete this booking. Please try again.'}));
            if(!response.ok){
                const details=Object.values(data.errors||{}).flat().join('\n');
                throw Error(details||data.message||'The selected appointment is unavailable. Choose another time.');
            }
            await Swal.fire({...options(),icon:'success',title:'Booking confirmed',text:data.message||'Appointment booked.',confirmButtonText:'View appointments',allowOutsideClick:false});
            if(data.redirect)window.location.assign(data.redirect);
        }catch(error){
            await Swal.fire({...options(),icon:'error',title:'Appointment not booked',text:error.message,confirmButtonText:'Review appointment'});
        }finally{busy=false;button.disabled=false;}
    });
}
