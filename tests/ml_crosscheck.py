import json, numpy as np
from sklearn.cluster import KMeans
d = json.load(open('/tmp/ml_php.json'))
M = {int(k):{int(a):b for a,b in v.items()} for k,v in json.load(open('/dev/stdin')).items()} if False else None
# rebuild matrix from DB seed (same as database.sql)
raw = {1:[82,76,91,68,74,85],2:[95,88,79,92,87,90],3:[45,52,61,48,55,42],4:[72,65,58,70,63,69],
       5:[64,71,38,59,66,52],6:[89,93,84,81,96,78],7:[55,47,60],8:[77,81,73,79,85,70]}
ok=True
def report(n,c,extra=""):
    global ok; ok&=bool(c); print(("PASS " if c else "FAIL ")+n, extra)

# 1) Regression + Pearson for every ordered pair
bad=0; n=0
for i,ri in d['reg'].items():
    for j,f in ri.items():
        i_,j_=int(i)-1,int(j)-1
        xs=[v[i_] for v in raw.values() if len(v)>max(i_,j_)]; ys=[v[j_] for v in raw.values() if len(v)>max(i_,j_)]
        m,b=np.polyfit(xs,ys,1); r=np.corrcoef(xs,ys)[0,1]; n+=1
        if abs(m-f['m'])>1e-3 or abs(b-f['b'])>2e-2 or abs(r-f['r'])>6e-3 or f['n']!=len(xs): bad+=1
report(f"linear regression slope/intercept/r match numpy on {n} subject pairs", bad==0, f"({bad} mismatches)")

# 2) K-means: compare partition with sklearn on complete students (k=3, same deterministic seeds)
comp=[1,2,3,4,5,6,8]; X=np.array([raw[i] for i in comp],float)
order=sorted(range(len(comp)), key=lambda i:X[i].mean()); init=X[[order[0],order[len(order)//2 if False else round(1*(len(comp)-1)/2)],order[-1]]]
km=KMeans(3,init=init,n_init=1).fit(X)
sk={}; 
for sid,l in zip(comp,km.labels_): sk.setdefault(l,set()).add(sid)
sk=sorted([frozenset(v) for v in sk.values()],key=lambda s:sorted(s))
ph=sorted([frozenset(g['ids']) for g in d['clusters']],key=lambda s:sorted(s))
report("k-means partition identical to scikit-learn (same init)", sk==ph, f"php={[sorted(s) for s in ph]}")
print("     groups:",[(g['label'],g['mean'],g['ids']) for g in d['clusters']])

# 3) KNN prediction for student 7 (CS504-506), k=3 inverse-distance
have=raw[7]; preds={}
for j in (3,4,5):
    c=[]
    for sid,v in raw.items():
        if sid==7 or len(v)<=j: continue
        dist=np.sqrt(np.mean([(have[k]-v[k])**2 for k in range(3)])); c.append((dist,v[j]))
    c.sort(); top=c[:3]; w=[1/(x+1) for x,_ in top]; preds[j+1]=int(np.floor(sum(wi*m for wi,(_,m) in zip(w,top))/sum(w)+0.5))
php={int(k):v for k,v in d['pred7']['pred'].items()}
report("KNN predictions for student 7 match independent implementation", preds==php, f"python={preds} php={php}")
print("     projected SGPA:",d['pred7']['sgpa'],"fails:",d['pred7']['fails'],"conf:",d['pred7']['conf'],"full:",d['pred7']['full'])

# 4) Anomaly model: recompute residual z-scores
allv=[(s,j,m) for s,v in raw.items() for j,m in enumerate(v)]
gm=np.mean([m for *_,m in allv]); sm={s:np.mean(v) for s,v in raw.items()}
subm={j:np.mean([v[j] for v in raw.values() if len(v)>j]) for j in range(6)}
res=[(s,j,m-(sm[s]+subm[j]-gm)) for s,j,m in allv]; sd=np.sqrt(np.mean([r*r for *_,r in res]))
exp=sorted((s,j+1) for s,j,r in res if abs(r/sd)>=1.8)
got=sorted((int(s),[k for k,sub in enumerate(['Data Structures & Algorithms','Database Management Systems','Computer Networks','Operating Systems','Software Engineering','Theory of Computation']) if sub==a['subject']][0]+1) for s,l in d['anoms'].items() for a in l)
report("outlier flags match independent z-score model", exp==got, f"expected={exp} php={got}")

# 5) Planner for student 1: verify gain math
cred=[4,4,4,4,3,3]; pts=lambda m:10 if m>=90 else 9 if m>=80 else 8 if m>=70 else 7 if m>=60 else 6 if m>=50 else 5 if m>=40 else 0
exp=[]
for k,m in enumerate(raw[1]):
    t=next((t for t in (40,50,60,70,80,90) if t>m),None)
    if t: exp.append((round((pts(t)-pts(m))*cred[k]/22/(t-m),4),k,t-m,round((pts(t)-pts(m))*cred[k]/22,2)))
# NB: gain-per-mark ties exist (e.g. 0.0227 twice), so compare scores, not positions
sc=sorted((e[0] for e in exp),reverse=True)[:4]; p=d['plan1']; got=[x['gain']/x['need'] for x in p]
report("planner ranks by gain-per-mark correctly", all(abs(a-b)<2e-3 for a,b in zip(sc,got)) and got==sorted(got,reverse=True), f"php={[(x['subject'][:14],x['need'],x['gain']) for x in p]}")
print("ALL ML CHECKS PASSED" if ok else "SOME ML CHECKS FAILED")
