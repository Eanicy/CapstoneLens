"""Resumable, CPU-only partial BGE triplet fine-tuning."""
from __future__ import annotations
import argparse,json,random,time,os,ctypes
from pathlib import Path
import torch
from torch.nn import functional as F
from transformers import AutoModel,AutoTokenizer
P="Represent this sentence for searching relevant passages: "
MIN_AVAILABLE_BYTES=2*1024**3
def available_ram():
 class S(ctypes.Structure): _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong),('total',ctypes.c_ulonglong),('available',ctypes.c_ulonglong),('a',ctypes.c_ulonglong),('b',ctypes.c_ulonglong),('c',ctypes.c_ulonglong),('d',ctypes.c_ulonglong),('e',ctypes.c_ulonglong)]
 s=S();s.length=ctypes.sizeof(s)
 if not ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(s)): raise ctypes.WinError()
 return s.available
def emb(m,b):
 o=m(**b).last_hidden_state; mask=b['attention_mask'].unsqueeze(-1); return F.normalize((o*mask).sum(1)/mask.sum(1).clamp(min=1),p=2,dim=1)
def validation_mrr(m,t,rows):
 m.eval(); out=[]
 with torch.no_grad():
  for key,prefix in [('title',True),('abstract',False)]:
   parts=[]
   for i in range(0,len(rows),8): parts.append(emb(m,t([((P if prefix else '')+r[key]['text']) for r in rows[i:i+8]],padding=True,truncation=True,max_length=128,return_tensors='pt')))
   out.append(torch.cat(parts))
 scores=out[0]@out[1].T
 return sum(1/(torch.argsort(scores[i],descending=True).tolist().index(i)+1) for i in range(len(rows)))/len(rows)
def main():
 a=argparse.ArgumentParser(); a.add_argument('--inputs',type=Path,required=True);a.add_argument('--model',type=Path,required=True);a.add_argument('--output',type=Path,required=True);a.add_argument('--max-steps',type=int,default=0);a.add_argument('--seed',type=int,default=42);a.add_argument('--margin',type=float,default=.1);a.add_argument('--resume',action='store_true');a.add_argument('--checkpoint-interval',type=int,default=100);a.add_argument('--validate',action='store_true');x=a.parse_args()
 if x.output.exists() and not x.resume: raise FileExistsError(x.output)
 if available_ram()<MIN_AVAILABLE_BYTES: raise RuntimeError('Available RAM is below the 2 GB training guard')
 torch.set_num_threads(4);torch.manual_seed(x.seed);random.seed(x.seed); rows=[json.loads(s) for s in (x.inputs/'train_triplets.jsonl').open(encoding='utf8')];random.shuffle(rows)
 t=AutoTokenizer.from_pretrained(x.model,local_files_only=True);m=AutoModel.from_pretrained(x.model,local_files_only=True)
 for p in m.parameters():p.requires_grad_(False)
 for layer in m.encoder.layer[-2:]:
  for p in layer.parameters():p.requires_grad_(True)
 opt=torch.optim.AdamW([p for p in m.parameters() if p.requires_grad],lr=1e-5);x.output.mkdir(parents=True); losses=[];start=time.time();limit=x.max_steps or len(rows)//2; checkpoint=x.output/'resume.pt'; offset=0
 if x.resume:
  state=torch.load(checkpoint,map_location='cpu',weights_only=False);m.load_state_dict(state['model']);opt.load_state_dict(state['optimizer']);offset=state['step'];random.setstate(state['python_random_state']);torch.set_rng_state(state['torch_rng_state'])
 def save(step):
  tmp=checkpoint.with_suffix('.tmp');torch.save({'model':m.state_dict(),'optimizer':opt.state_dict(),'step':step,'seed':x.seed,'margin':x.margin,'python_random_state':random.getstate(),'torch_rng_state':torch.get_rng_state()},tmp);os.replace(tmp,checkpoint)
 for step in range(offset,limit):
  if available_ram()<MIN_AVAILABLE_BYTES: raise RuntimeError('RAM guard fell below 2 GB during training')
  batch=rows[step*2:step*2+2]
  if len(batch)<2:break
  opt.zero_grad(set_to_none=True); fields=[]
  for key,prefix in [('anchor',True),('positive',False),('negative',False)]: fields.append(t([((P if prefix else '')+r[key]['text']) for r in batch],padding=True,truncation=True,max_length=128,return_tensors='pt'))
  q,pos,neg=[emb(m,b) for b in fields]; loss=F.triplet_margin_with_distance_loss(q,pos,neg,distance_function=lambda u,v:1-F.cosine_similarity(u,v),margin=x.margin)
  if not torch.isfinite(loss):raise RuntimeError('non-finite loss')
  loss.backward();opt.step();losses.append(float(loss.detach()));
  if (step+1)%x.checkpoint_interval==0: save(step+1)
  if (step+1)%100==0: print(json.dumps({'step':step+1,'loss':losses[-1],'elapsed':time.time()-start}),flush=True)
 save(limit); os.replace(checkpoint,x.output/'checkpoint.pt')
 report={'steps':len(losses),'loss_first':losses[0],'loss_last':losses[-1],'margin':x.margin,'seconds':time.time()-start,'trainable_parameters':sum(p.numel() for p in m.parameters() if p.requires_grad),'mode':'cpu_float32_final_two_blocks'}
 if x.validate:
  val=[json.loads(line) for line in (x.inputs/'split_manifest.jsonl').open(encoding='utf8') if json.loads(line)['split']=='validation']; report['validation_mrr']=validation_mrr(m,t,val); torch.save({'model':m.state_dict(),'validation_mrr':report['validation_mrr']},x.output/'best.pt')
 (x.output/'report.json').write_text(json.dumps(report,indent=2),encoding='utf8')
if __name__=='__main__':main()
