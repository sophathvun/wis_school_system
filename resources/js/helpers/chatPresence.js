export function chatPresenceLabel(user,now=Date.now()){
    if(user?.online||user?.is_current_user)return 'Online now';
    if(!user?.last_seen_at)return 'Offline';
    const seen=Date.parse(user.last_seen_at);
    if(!Number.isFinite(seen))return 'Offline';
    const minutes=Math.max(1,Math.floor((now-seen)/60000));
    const units=[['year',525600],['month',43200],['week',10080],['day',1440],['hour',60],['minute',1]];
    const [unit,size]=units.find(([,size])=>minutes>=size);
    const count=Math.floor(minutes/size);
    return `Offline · last seen ${count.toLocaleString('en-US')} ${unit}${count===1?'':'s'} ago`;
}
