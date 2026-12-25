// a2_image applies an antialiased alpha mask once, outside the UI renderer.
package main
import("flag";"fmt";"image";_ "image/jpeg";_ "image/gif";"image/png";"math";"os")
func coverage(x,y,w,h,r int) float64 {
 if r==0 || (x>=r&&x<w-r)||(y>=r&&y<h-r){return 1}
 cx:=float64(r);cy:=float64(r);if x>=w-r{cx=float64(w-r)};if y>=h-r{cy=float64(h-r)}
 // Integrate horizontal coverage across 16 sub-pixel rows, like a vector mask.
 total:=0.0;rr:=float64(r*r)
 for i:=0;i<16;i++ {dy:=float64(y)+(float64(i)+.5)/16-cy;d:=math.Sqrt(math.Max(0,rr-dy*dy));a:=math.Max(float64(x),cx-d);b:=math.Min(float64(x+1),cx+d);total+=math.Max(0,b-a)}
 return math.Min(1,total/16)
}
func resizeMask(src image.Image,w,h,r int,fit string)*image.NRGBA{
 dst:=image.NewNRGBA(image.Rect(0,0,w,h));b:=src.Bounds();sw,sh:=b.Dx(),b.Dy();iw,ih:=float64(w),float64(h);ox,oy:=0.0,0.0
 if fit=="portrait"{scale:=math.Max(float64(w)/float64(sw),float64(h)/float64(sh));iw=float64(sw)*scale;ih=float64(sh)*scale;ox=(iw-float64(w))/2;oy=math.Min((ih-float64(h))/2,float64(w)*.2)} else if fit=="cover"{scale:=math.Max(float64(w)/float64(sw),float64(h)/float64(sh));iw=float64(sw)*scale;ih=float64(sh)*scale;ox=(iw-float64(w))/2;oy=(ih-float64(h))/2}
 clamp:=func(v,max int)int{if v<0{return 0};if v>=max{return max-1};return v}
 for y:=0;y<h;y++{sy:=(float64(y)+oy+.5)*float64(sh)/ih-.5;y0:=int(math.Floor(sy));fy:=sy-float64(y0)
  for x:=0;x<w;x++{mask:=coverage(x,y,w,h,r);if mask==0{continue};sx:=(float64(x)+ox+.5)*float64(sw)/iw-.5;x0:=int(math.Floor(sx));fx:=sx-float64(x0)
   var sum [4]float64
   for j:=0;j<2;j++{wy:=1-fy;if j==1{wy=fy};for i:=0;i<2;i++{wx:=1-fx;if i==1{wx=fx};cr,cg,cb,ca:=src.At(b.Min.X+clamp(x0+i,sw),b.Min.Y+clamp(y0+j,sh)).RGBA();weight:=wx*wy;sum[0]+=float64(cr)*weight;sum[1]+=float64(cg)*weight;sum[2]+=float64(cb)*weight;sum[3]+=float64(ca)*weight}}
   if sum[3]<=0{continue};p:=dst.PixOffset(x,y);for k:=0;k<3;k++{dst.Pix[p+k]=uint8(math.Max(0,math.Min(255,math.Round(sum[k]*255/sum[3]))))};dst.Pix[p+3]=uint8(math.Max(0,math.Min(255,math.Round(sum[3]*mask/257))))
  }
 };return dst
}
func run()error{
 in:=flag.String("in","","source image");out:=flag.String("out","","atomic PNG destination");w:=flag.Int("w",0,"width");h:=flag.Int("h",0,"height");r:=flag.Int("r",0,"corner radius");fit:=flag.String("fit","stretch","stretch, cover or portrait");flag.Parse()
 if *w<1||*h<1||*w>1920||*h>1080||*r<0||*r>int(math.Min(float64(*w),float64(*h))/2)||*in==""||*out==""{return fmt.Errorf("invalid dimensions or paths")}
 if *fit!="stretch"&&*fit!="cover"&&*fit!="portrait"{return fmt.Errorf("invalid fit")}
 f,e:=os.Open(*in);if e!=nil{return e};defer f.Close();cfg,_,e:=image.DecodeConfig(f);if e!=nil{return e};if cfg.Width<1||cfg.Height<1||cfg.Width>8192||cfg.Height>8192||int64(cfg.Width)*int64(cfg.Height)>24000000{return fmt.Errorf("source too large")};if _,e=f.Seek(0,0);e!=nil{return e};src,_,e:=image.Decode(f);if e!=nil{return e};img:=resizeMask(src,*w,*h,*r,*fit)
 tmp:=fmt.Sprintf("%s.tmp.%d",*out,os.Getpid());g,e:=os.OpenFile(tmp,os.O_CREATE|os.O_TRUNC|os.O_WRONLY,0644);if e!=nil{return e};defer os.Remove(tmp);enc:=png.Encoder{CompressionLevel:png.BestSpeed};e=enc.Encode(g,img);ce:=g.Close();if e!=nil{return e};if ce!=nil{return ce};return os.Rename(tmp,*out)
}
func main(){if e:=run();e!=nil{fmt.Fprintln(os.Stderr,e);os.Exit(1)}}
