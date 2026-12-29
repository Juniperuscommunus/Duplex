// a2_image applies an antialiased alpha mask once, outside the UI renderer.
package main
import("flag";"fmt";"image";_ "image/gif";"image/png";"image/jpeg";"image/draw";"math";"os")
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
// resizeFanart converts opaque source pixels once and interpolates packed RGB.
// The general alpha-mask resizer is intentionally kept for portraits/covers.
func resizeFanart(src image.Image,w,h int) image.Image {
 if op,ok:=src.(interface{Opaque()bool});ok&&!op.Opaque(){return resizeMask(src,w,h,0,"cover")}
 b:=src.Bounds();sw,sh:=b.Dx(),b.Dy();rgb:=image.NewRGBA(image.Rect(0,0,sw,sh));draw.Draw(rgb,rgb.Bounds(),src,b.Min,draw.Src)
 scale:=math.Max(float64(w)/float64(sw),float64(h)/float64(sh));ox:=(float64(sw)-float64(w)/scale)/2;oy:=(float64(sh)-float64(h)/scale)/2
 type sample struct{a,b,f int};axis:=func(n,size int,offset float64)[]sample{out:=make([]sample,n);for i:=range out{v:=(float64(i)+.5)/scale-.5+offset;lo:=int(math.Floor(v));f:=int(math.Round((v-float64(lo))*256));hi:=lo+1;if lo<0{lo=0};if lo>=size{lo=size-1};if hi<0{hi=0};if hi>=size{hi=size-1};out[i]=sample{lo,hi,f}};return out}
 xs,ys:=axis(w,sw,ox),axis(h,sh,oy);dst:=image.NewRGBA(image.Rect(0,0,w,h))
 for y,q:=range ys{row0,row1:=q.a*rgb.Stride,q.b*rgb.Stride;for x,p:=range xs{a,b,c,d:=row0+p.a*4,row0+p.b*4,row1+p.a*4,row1+p.b*4;pos:=y*dst.Stride+x*4;wx,wy:=256-p.f,256-q.f;for k:=0;k<3;k++{top:=int(rgb.Pix[a+k])*wx+int(rgb.Pix[b+k])*p.f;bot:=int(rgb.Pix[c+k])*wx+int(rgb.Pix[d+k])*p.f;dst.Pix[pos+k]=uint8((top*wy+bot*q.f+32768)>>16)};dst.Pix[pos+3]=255}}
 return dst
}
// preparedCard makes one immutable background, mask and title bitmap. It is
// invoked only by the artwork worker; the navigation process never decodes.
func ensureTitleContrast(mark *image.NRGBA){
 var light,weight float64
 for i:=0;i<len(mark.Pix);i+=4{a:=float64(mark.Pix[i+3]);light+=a*(.2126*float64(mark.Pix[i])+.7152*float64(mark.Pix[i+1])+.0722*float64(mark.Pix[i+2]));weight+=a}
 if weight==0||light/weight>=65{return}
 for i:=0;i<len(mark.Pix);i+=4{r,g,b:=int(mark.Pix[i]),int(mark.Pix[i+1]),int(mark.Pix[i+2]);hi:=r;if g>hi{hi=g};if b>hi{hi=b};lo:=r;if g<lo{lo=g};if b<lo{lo=b};if hi<100&&hi-lo<40{v:=uint8(230-(r+g+b)/12);mark.Pix[i]=v;mark.Pix[i+1]=v;mark.Pix[i+2]=v}}
}
func saveTitle(path string,mark *image.NRGBA)error{
 if path==""{return nil};tmp:=fmt.Sprintf("%s.tmp.%d",path,os.Getpid());f,e:=os.OpenFile(tmp,os.O_CREATE|os.O_TRUNC|os.O_WRONLY,0644);if e!=nil{return e};defer os.Remove(tmp);enc:=png.Encoder{CompressionLevel:png.BestSpeed};e=enc.Encode(f,mark);ce:=f.Close();if e!=nil{return e};if ce!=nil{return ce};return os.Rename(tmp,path)
}
func preparedCard(in,mask,logo,out,titleOut string)error{
 decode:=func(path string)(image.Image,error){f,e:=os.Open(path);if e!=nil{return nil,e};defer f.Close();c,_,e:=image.DecodeConfig(f);if e!=nil{return nil,e};if c.Width<1||c.Height<1||int64(c.Width)*int64(c.Height)>24000000{return nil,fmt.Errorf("invalid source size")};f.Seek(0,0);im,_,e:=image.Decode(f);return im,e}
 bg,e:=decode(in);if e!=nil{return e};dst:=image.NewRGBA(image.Rect(0,0,1920,1080));var fan image.Image=bg;if bg.Bounds().Dx()!=1920||bg.Bounds().Dy()!=1080{fan=resizeFanart(bg,1920,1080)};draw.Draw(dst,dst.Bounds(),fan,fan.Bounds().Min,draw.Src)
 shade,e:=decode(mask);if e!=nil{return e};if shade.Bounds().Dx()!=1920||shade.Bounds().Dy()!=1080{return fmt.Errorf("invalid mask")};draw.Draw(dst,dst.Bounds(),shade,shade.Bounds().Min,draw.Over)
 if logo!=""{mark,e:=decode(logo);if e!=nil{return e};b:=mark.Bounds();k:=math.Min(715/float64(b.Dx()),132/float64(b.Dy()));w:=int(math.Max(1,math.Round(float64(b.Dx())*k)));h:=int(math.Max(1,math.Round(float64(b.Dy())*k)));scaled:=resizeMask(mark,w,h,0,"stretch");ensureTitleContrast(scaled);if e=saveTitle(titleOut,scaled);e!=nil{return e};r:=image.Rect(96+(715-w)/2,25+(132-h)/2,96+(715+w)/2,25+(132+h)/2);draw.Draw(dst,r,scaled,image.Point{},draw.Over)}
 tmp:=fmt.Sprintf("%s.tmp.%d",out,os.Getpid());f,e:=os.OpenFile(tmp,os.O_CREATE|os.O_TRUNC|os.O_WRONLY,0644);if e!=nil{return e};defer os.Remove(tmp);e=jpeg.Encode(f,dst,&jpeg.Options{Quality:95});ce:=f.Close();if e!=nil{return e};if ce!=nil{return ce};return os.Rename(tmp,out)
}
func run()error{
 in:=flag.String("in","","source image");out:=flag.String("out","","atomic PNG destination");w:=flag.Int("w",0,"width");h:=flag.Int("h",0,"height");r:=flag.Int("r",0,"corner radius");fit:=flag.String("fit","stretch","stretch, cover or portrait");card:=flag.Bool("card",false,"prepare a full-screen card");mask:=flag.String("mask","","theme mask");logo:=flag.String("logo","","optional title image");titleOut:=flag.String("title-out","","prepared title PNG");flag.Parse();if *card{if *in==""||*out==""||*mask==""{return fmt.Errorf("missing card paths")};return preparedCard(*in,*mask,*logo,*out,*titleOut)}
 if *w<1||*h<1||*w>1920||*h>1080||*r<0||*r>int(math.Min(float64(*w),float64(*h))/2)||*in==""||*out==""{return fmt.Errorf("invalid dimensions or paths")}
 if *fit!="stretch"&&*fit!="cover"&&*fit!="portrait"{return fmt.Errorf("invalid fit")}
 f,e:=os.Open(*in);if e!=nil{return e};defer f.Close();cfg,_,e:=image.DecodeConfig(f);if e!=nil{return e};if cfg.Width<1||cfg.Height<1||cfg.Width>8192||cfg.Height>8192||int64(cfg.Width)*int64(cfg.Height)>24000000{return fmt.Errorf("source too large")};if _,e=f.Seek(0,0);e!=nil{return e};src,_,e:=image.Decode(f);if e!=nil{return e};img:=resizeMask(src,*w,*h,*r,*fit)
 tmp:=fmt.Sprintf("%s.tmp.%d",*out,os.Getpid());g,e:=os.OpenFile(tmp,os.O_CREATE|os.O_TRUNC|os.O_WRONLY,0644);if e!=nil{return e};defer os.Remove(tmp);enc:=png.Encoder{CompressionLevel:png.BestSpeed};e=enc.Encode(g,img);ce:=g.Close();if e!=nil{return e};if ce!=nil{return ce};return os.Rename(tmp,*out)
}
func main(){if e:=run();e!=nil{fmt.Fprintln(os.Stderr,e);os.Exit(1)}}
