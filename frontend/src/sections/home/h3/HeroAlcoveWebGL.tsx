import { useEffect, useRef } from "react";

interface HeroAlcoveWebGLProps {
  showGlass: boolean;
  showAtmo: boolean;
  flaring: boolean;
  isLight?: boolean;
  onStatusChange?: (active: boolean) => void;
}

const VS = `#version 300 es
void main(){vec2 p=vec2(gl_VertexID==1?3.:-1.,gl_VertexID==2?3.:-1.);gl_Position=vec4(p,0,1);}`;

const FS = `#version 300 es
precision highp float;
uniform vec2 uRes;uniform float uTime,uFlare,uLight;uniform int uMode;out vec4 fragColor;
float h12(vec2 p){vec3 q=fract(p.xyx*.1031);q+=dot(q,q.yzx+33.33);return fract((q.x+q.y)*q.z);}
vec2 h22(vec2 p){vec3 q=fract(p.xyx*vec3(.1031,.103,.0973));q+=dot(q,q.yzx+33.33);return fract((q.xx+q.yz)*q.zy);}
float vn(vec2 p){vec2 i=floor(p),f=fract(p);f*=f*(3.-2.*f);return mix(mix(h12(i),h12(i+vec2(1,0)),f.x),mix(h12(i+vec2(0,1)),h12(i+1.),f.x),f.y);}
float fbm(vec2 p){float s=0.,a=.5;mat2 r=mat2(.8,-.6,.6,.8);for(int i=0;i<4;i++){s+=a*vn(p);p=r*p*2.02+vec2(1.7,9.2);a*=.5;}return s;}
float sdGlass(vec2 p){float d=p.y<208.?(length((p-vec2(226,208))/vec2(116.5,120.5))-1.)*118.5:109.5-p.x;return max(d,p.y-348.5);}
float skyY(float x){
  float y=316.;
  if(x>110.&&x<144.)y=min(y,max(284.+abs(x-127.)*1.4,284.));
  if(x>=144.&&x<178.)y=min(y,294.+4.*step(164.,x));
  if(x>=154.&&x<166.)y=min(y,281.+abs(x-160.)*1.7);
  if(x>=182.&&x<=210.)y=min(y,min(230.+abs(x-196.)*6.4,274.+abs(x-196.)*2.1));
  if(x>206.&&x<226.)y=min(y,295.+abs(x-218.)*1.3);
  return y;
}
vec3 nightSky(vec2 p,float t){
  float yn=clamp((p.y-88.)/262.,0.,1.);
  vec3 c=mix(vec3(.026,.048,.098),vec3(.085,.138,.235),smoothstep(0.,.62,yn));
  c=mix(c,vec3(.130,.156,.224),smoothstep(.58,1.,yn));
  vec2 mp=vec2(187.,146.);float md=length(p-mp);
  c+=vec3(.50,.66,.90)*exp(-md*.022)*.26+vec3(.88,.93,1.)*exp(-md*.085)*.34;
  vec2 w=vec2(fbm(p*.013+vec2(t*.010,0.)),fbm(p*.013+vec2(4.2,t*.007)));
  float cl=smoothstep(.40,.80,fbm(p*.018+w*.65+vec2(t*.012,-t*.004)));
  float mLit=exp(-md*.015);
  c=mix(c,mix(vec3(.048,.078,.145),vec3(.30,.42,.60),mLit*.58),cl*.44*(1.-yn*.46));
  vec2 sc=floor(p*.36),sf=fract(p*.36)-.5;
  float sh=h12(sc);
  if(sh>.968){float tw=.65+.35*sin(t*1.6+sh*62.);c+=vec3(.82,.90,1.)*smoothstep(.24,.03,length(sf))*tw*(1.-cl*.65)*(1.-yn*.78)*.62;}
  float dM=length(p-mp)-13.2,dC=length(p-(mp+vec2(5.0,-3.2)))-11.0;
  float cres=smoothstep(.9,-.9,max(dM,-dC));
  c=mix(c,mix(vec3(.84,.88,.94),vec3(1.,.98,.93),smoothstep(-10.,8.,(p.x-mp.x)*.6-(p.y-mp.y)*.5)),cres);
  float ridge=262.+sin(p.x*.052)*11.+sin(p.x*.13+1.4)*4.5;
  if(p.y>ridge){c=mix(c,vec3(.052,.082,.145),.62);c+=vec3(.16,.24,.38)*exp(-(p.y-ridge)*.09)*.18;}
  float sy=skyY(p.x);
  if(p.y>sy){
    c=mix(vec3(.014,.022,.042),vec3(.034,.044,.068),smoothstep(sy,348.,p.y));
    c+=vec3(.20,.30,.48)*exp(-(p.y-sy)*.55)*.26;
  }
  vec2 bks[6]=vec2[6](vec2(126,304),vec2(133,304),vec2(159,302),vec2(196,298),vec2(196,276),vec2(216,314));
  float br[6]=float[6](3.2,2.6,3.0,3.6,2.8,3.0);
  for(int i=0;i<6;i++){
    float d=length(p-bks[i]);
    float halo=exp(-d*.20)*(.42+.06*sin(t*1.4+float(i)*2.3));
    c+=vec3(1.,.72,.34)*halo*.58+vec3(1.,.92,.70)*smoothstep(br[i],br[i]*.25,d)*.82;
  }
  c+=vec3(.14,.21,.34)*smoothstep(235.,348.,p.y)*.16;
  return c;
}
vec3 quietDrops(vec2 uv,float t){
  vec2 o=vec2(0);float mask=0.;
  vec2 asp=vec2(2.6,1.15);vec2 st=uv*asp;st.y-=t*.18;
  vec2 id=floor(st),gv=fract(st)-.5;
  vec2 rnd=h22(id+19.3);
  if(rnd.x>.64){
    float px=(rnd.y-.5)*.44;
    float py=sin(t*.85+rnd.x*6.283)*.22;
    vec2 dp=gv-vec2(px,py);
    float d=length(dp/vec2(.11,.15));
    float m=smoothstep(1.,.25,d);
    o+=dp*m*.35;mask=max(mask,m*.55);
  }
  return vec3(o,mask);
}
float rainLines(vec2 p,float t){
  float s=0.;
  for(int i=0;i<2;i++){
    float fi=float(i),sc=fi==0.?1.:1.35;
    vec2 rp=vec2(p.x*.15+p.y*.045,p.y*.035)*sc;rp.y-=t*(2.1+fi*.7);
    vec2 id=floor(rp),gv=fract(rp);float r=h12(id+fi*31.);
    if(r>.72){
      float x=abs(gv.x-.22-r*.56);
      float y=smoothstep(0.,.22,gv.y)*smoothstep(1.,.55,gv.y);
      s+=smoothstep(.042,.008,x)*y*(.24-fi*.07);
    }
  }
  return s;
}
float smokeMask(vec2 p,vec2 emb,float t){
  float dy=emb.y-p.y;if(dy<-4.||dy>156.)return 0.;
  float u=clamp(dy/150.,0.,1.);
  float sw=sin(dy*.052-t*1.12)*6.8*smoothstep(0.,.55,u)+cos(dy*.028-t*.72)*4.2*u;
  vec2 q=vec2(p.x-emb.x-sw,dy);
  float e=.04;
  float n1=fbm(q*.048+vec2(0.,-t*.48));
  float n2=fbm((q+vec2(e,0.))*.048+vec2(0.,-t*.48));
  float n3=fbm((q+vec2(0.,e))*.048+vec2(0.,-t*.48));
  vec2 curl=vec2((n3-n1)/e,-(n2-n1)/e)*(.10+.36*u);
  vec2 qp=q+curl*1.9;
  float w=mix(1.7,18.5,pow(u,.82));
  float core=exp(-(qp.x*qp.x)/(w*w));
  float wisps=.52+.48*fbm(qp*.082+vec2(2.4,-t*.56));
  float edge=smoothstep(0.,.06,u)*smoothstep(1.,.26,u);
  return core*wisps*edge;
}
vec3 aces(vec3 x){return clamp((x*(2.51*x+.03))/(x*(2.43*x+.59)+.14),0.,1.);}
void main(){
  vec2 p=vec2(gl_FragCoord.x/uRes.x*226.,(1.-gl_FragCoord.y/uRes.y)*354.),emb=vec2(38,189);
  float t=uTime;
  if(uMode==0){
    float dG=sdGlass(p);
    if(dG>=1.2){fragColor=vec4(0);return;}
    vec2 gp=(p-vec2(110,88))/116.;
    vec3 dr=quietDrops(gp,t);
    vec2 rp=p+dr.xy*5.5;
    vec3 col=nightSky(rp,t);
    col+=vec3(.68,.80,.96)*rainLines(p,t)*.40;
    col+=vec3(.88,.94,1.)*pow(dr.z,2.4)*.14;
    col+=vec3(.92,.64,.36)*exp(-length(p-emb)*.015)*.05;
    float edgeAO=smoothstep(-16.,-1.,dG);
    col*=1.-edgeAO*.24;
    float a=smoothstep(1.2,-.8,dG);
    fragColor=vec4(aces(col*1.08),a);
    return;
  }
  vec3 col=vec3(0);float alpha=0.;
  float edgeFade=smoothstep(2.,28.,p.x)*smoothstep(2.,26.,p.y)*smoothstep(350.,334.,p.y);
  if(uLight<.5){
    float rayProj=(p.x-224.)*.52+(p.y-106.)*.85;
    float rayBeam=smoothstep(-110.,55.,rayProj)*smoothstep(230.,-25.,rayProj)*smoothstep(74.,112.,p.y)*smoothstep(344.,212.,p.y);
    float raySpread=smoothstep(32.,142.,p.x);
    float shaft=rayBeam*raySpread*(.58+.42*fbm(vec2(rayProj*.024,p.y*.018-t*.04)));
    col+=vec3(.56,.72,.96)*shaft*.11;alpha=max(alpha,shaft*.12);
  }
  float sm=smokeMask(p,emb,t)*edgeFade;
  if(sm>.003){
    float dy=clamp((emb.y-p.y)/140.,0.,1.);
    vec3 sColDark=mix(vec3(1.,.74,.46),vec3(.78,.84,.94),smoothstep(.04,.58,dy));
    vec3 sColLight=mix(vec3(.88,.72,.58),vec3(.68,.61,.55),smoothstep(.04,.58,dy));
    vec3 sCol=mix(sColDark,sColLight,uLight);
    float smOp=mix(.72,.30,uLight);
    col+=sCol*sm*smOp;alpha=max(alpha,sm*mix(.66,.26,uLight));
  }
  float dE=length(p-emb);
  float pulse=1.+.07*sin(t*2.6)+uFlare*.75;
  float halo=exp(-dE*mix(.075,.11,uLight))*pulse*edgeFade;
  float core=exp(-dE*.28)*pulse;
  col+=vec3(.96,.46,.18)*halo*mix(.46,.32,uLight)+vec3(1.,.86,.56)*core*1.12;
  alpha=max(alpha,clamp(halo*mix(.44,.28,uLight)+core*.82,0.,1.));
  for(int i=0;i<3;i++){
    float fi=float(i);
    float age=fract(t*(.22+fi*.07)+fi*.33);
    vec2 sp=emb+vec2(sin(age*5.4+fi*2.1)*(4.5+fi*2.8),-age*(34.+fi*14.));
    float dS=length(p-sp);
    float sInt=exp(-dS*1.1)*(1.-age)*(.75+uFlare*.6)*edgeFade;
    col+=vec3(1.,.82,.44)*sInt;alpha=max(alpha,sInt*.78);
  }
  fragColor=vec4(aces(col),clamp(alpha*edgeFade,0.,1.));
}`;

function isReducedMotion(): boolean {
  if (typeof window === "undefined" || typeof document === "undefined") return false;
  const h = document.documentElement;
  if (h.getAttribute("data-hw-motion") === "reduced") return true;
  if (h.getAttribute("data-hw-motion") === "on") return false;
  return window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;
}

interface GLContextState {
  gl: WebGL2RenderingContext;
  prog: WebGLProgram;
  vao: WebGLVertexArrayObject | null;
  uRes: WebGLUniformLocation | null;
  uTime: WebGLUniformLocation | null;
  uFlare: WebGLUniformLocation | null;
  uLight: WebGLUniformLocation | null;
  uMode: WebGLUniformLocation | null;
  mode: number;
}

function initGL(canvas: HTMLCanvasElement, mode: number): GLContextState | null {
  const gl = canvas.getContext("webgl2", {
    alpha: true,
    premultipliedAlpha: false,
    antialias: true,
    powerPreference: "low-power",
  });
  if (!gl) return null;

  const compile = (type: number, src: string): WebGLShader | null => {
    const s = gl.createShader(type);
    if (!s) return null;
    gl.shaderSource(s, src);
    gl.compileShader(s);
    if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
      gl.deleteShader(s);
      return null;
    }
    return s;
  };

  const vs = compile(gl.VERTEX_SHADER, VS);
  const fs = compile(gl.FRAGMENT_SHADER, FS);
  if (!vs || !fs) {
    if (vs) gl.deleteShader(vs);
    if (fs) gl.deleteShader(fs);
    return null;
  }

  const prog = gl.createProgram();
  if (!prog) {
    gl.deleteShader(vs);
    gl.deleteShader(fs);
    return null;
  }
  gl.attachShader(prog, vs);
  gl.attachShader(prog, fs);
  gl.linkProgram(prog);
  gl.deleteShader(vs);
  gl.deleteShader(fs);
  if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
    gl.deleteProgram(prog);
    return null;
  }

  return {
    gl,
    prog,
    vao: gl.createVertexArray(),
    uRes: gl.getUniformLocation(prog, "uRes"),
    uTime: gl.getUniformLocation(prog, "uTime"),
    uFlare: gl.getUniformLocation(prog, "uFlare"),
    uLight: gl.getUniformLocation(prog, "uLight"),
    uMode: gl.getUniformLocation(prog, "uMode"),
    mode,
  };
}

function drawPass(ctx: GLContextState | null, tSec: number, flare: number, isLight: boolean) {
  if (!ctx) return;
  const { gl, prog, vao, uRes, uTime, uFlare, uLight, uMode, mode } = ctx;
  gl.viewport(0, 0, gl.canvas.width, gl.canvas.height);
  gl.clearColor(0, 0, 0, 0);
  gl.clear(gl.COLOR_BUFFER_BIT);
  gl.useProgram(prog);
  gl.bindVertexArray(vao);
  gl.uniform2f(uRes, gl.canvas.width, gl.canvas.height);
  gl.uniform1f(uTime, tSec);
  gl.uniform1f(uFlare, flare);
  gl.uniform1f(uLight, isLight ? 1 : 0);
  gl.uniform1i(uMode, mode);
  gl.drawArrays(gl.TRIANGLES, 0, 3);
}

/**
 * Lightweight raw WebGL2 GLSL micro-shader (~3.6 KB gz, zero Three.js)
 * powering the default Ember Dark alcove window glass (Layer 1) and
 * foreground moonlight / curl-noise incense smoke / ember bloom (Layer 4).
 */
export function HeroAlcoveWebGL({ showGlass, showAtmo, flaring, isLight = false, onStatusChange }: HeroAlcoveWebGLProps) {
  const glassRef = useRef<HTMLCanvasElement | null>(null);
  const atmoRef = useRef<HTMLCanvasElement | null>(null);
  const flareRef = useRef(0);
  const flaringPropRef = useRef(flaring);
  const isLightRef = useRef(isLight);

  useEffect(() => {
    flaringPropRef.current = flaring;
    if (flaring) {
      flareRef.current = 1;
    }
  }, [flaring]);

  useEffect(() => {
    isLightRef.current = isLight;
  }, [isLight]);

  useEffect(() => {
    if (!showGlass && !showAtmo) {
      onStatusChange?.(false);
      return;
    }

    const gGlass = showGlass && glassRef.current ? initGL(glassRef.current, 0) : null;
    const gAtmo = showAtmo && atmoRef.current ? initGL(atmoRef.current, 1) : null;
    const ok = (!showGlass || Boolean(gGlass)) && (!showAtmo || Boolean(gAtmo));
    onStatusChange?.(ok);
    if (!ok) return;

    let rafId = 0;
    let visible = true;
    const t0 = performance.now();

    const renderStatic = () => {
      drawPass(gGlass, 1.4, flareRef.current, isLightRef.current);
      drawPass(gAtmo, 1.4, flareRef.current, isLightRef.current);
    };

    const tick = (now: number) => {
      if (!visible || document.hidden) {
        rafId = 0;
        return;
      }
      if (isReducedMotion()) {
        renderStatic();
        rafId = 0;
        return;
      }
      const tSec = 1.4 + (now - t0) * 0.001;
      if (flaringPropRef.current) {
        flareRef.current = Math.min(1, flareRef.current + 0.08);
      } else {
        flareRef.current = Math.max(0, flareRef.current - 0.025);
      }
      drawPass(gGlass, tSec, flareRef.current, isLightRef.current);
      drawPass(gAtmo, tSec, flareRef.current, isLightRef.current);
      rafId = window.requestAnimationFrame(tick);
    };

    const startLoop = () => {
      if (isReducedMotion()) {
        renderStatic();
        return;
      }
      if (!rafId && visible && !document.hidden) {
        rafId = window.requestAnimationFrame(tick);
      }
    };

    const onVisChange = () => {
      if (document.hidden) {
        if (rafId) {
          window.cancelAnimationFrame(rafId);
          rafId = 0;
        }
      } else {
        startLoop();
      }
    };

    const targetEl = glassRef.current || atmoRef.current;
    const io =
      typeof IntersectionObserver !== "undefined" && targetEl
        ? new IntersectionObserver(
            (entries) => {
              visible = entries[0]?.isIntersecting ?? true;
              if (visible) {
                startLoop();
              } else if (rafId) {
                window.cancelAnimationFrame(rafId);
                rafId = 0;
              }
            },
            { threshold: 0.01 }
          )
        : null;
    if (io && targetEl) io.observe(targetEl);

    const mo = new MutationObserver(() => {
      if (isReducedMotion()) {
        if (rafId) {
          window.cancelAnimationFrame(rafId);
          rafId = 0;
        }
        renderStatic();
      } else {
        startLoop();
      }
    });
    mo.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-motion"],
    });

    document.addEventListener("visibilitychange", onVisChange);
    startLoop();

    return () => {
      if (rafId) window.cancelAnimationFrame(rafId);
      document.removeEventListener("visibilitychange", onVisChange);
      io?.disconnect();
      mo.disconnect();
      if (gGlass) {
        if (gGlass.vao) gGlass.gl.deleteVertexArray(gGlass.vao);
        gGlass.gl.deleteProgram(gGlass.prog);
      }
      if (gAtmo) {
        if (gAtmo.vao) gAtmo.gl.deleteVertexArray(gAtmo.vao);
        gAtmo.gl.deleteProgram(gAtmo.prog);
      }
    };
  }, [showGlass, showAtmo, onStatusChange]);

  return (
    <>
      {showGlass && (
        <canvas
          ref={glassRef}
          className="alcove-gl-glass"
          width={452}
          height={708}
          aria-hidden="true"
        />
      )}
      {showAtmo && (
        <canvas
          ref={atmoRef}
          className="alcove-gl-atmo"
          width={452}
          height={708}
          aria-hidden="true"
        />
      )}
    </>
  );
}
