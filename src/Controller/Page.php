<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;



class Page extends AbstractController 
{
   

    public function __construct(private TranslatorInterface $translator)
    {
        
    }
    #[Route("/", name: "homepage")]
    public function index() 
    {
        return $this->render('base.html.twig',[
            'title'=>$this->translator->trans('app.name')
        ]);
    }

    #[Route("/about", name: "about")]
    public function about() 
    {
        return $this->render('Page/about.html.twig',[
            'title'=>$this->translator->trans('about.title'),
            'body'=>'About'
        ]);
    }

    #[Route("/privacy", name: "privacy")]
    public function privacy()
    {
        return $this->render('Page/privacy.html.twig', [
            'title' => $this->translator->trans('privacy.title'),
        ]);
    }
    
}
